<?php

namespace App\Http\Controllers;

use App\Models\Share;
use App\Services\ShareAccess;
use App\Services\ShareConfigWriter;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ShareController
{
    /**
     * Samba section names that already mean something to smbd.
     */
    private const RESERVED_NAMES = ['global', 'homes', 'printers', 'print$', 'ipc$'];

    public function __construct(private ShareConfigWriter $writer, private ShareAccess $access)
    {
    }

    /**
     * Display the share list along with the add-share form.
     */
    public function list()
    {
        return view('shares', [
            'shares' => Share::orderBy('name')->get(),
            'storageRoots' => config('kellari.storage_roots'),
        ]);
    }

    /**
     * Store a newly created share and regenerate the daemon configs.
     */
    public function store(Request $request)
    {
        $share = Share::create($this->validated($request));

        return $this->applied('Share added.', [$share]);
    }

    /**
     * Update an existing share and regenerate the daemon configs.
     */
    public function update(Request $request, Share $share)
    {
        $share->update($this->validated($request, $share));

        // Going through a full folder takes a while, so only when it can matter.
        return $this->applied('Share updated.', $share->wasChanged(['path', 'dlna_enabled']) ? [$share] : []);
    }

    /**
     * Remove the share and regenerate the daemon configs. The shared files
     * themselves are left untouched.
     */
    public function destroy(Share $share)
    {
        $share->delete();

        return $this->applied('Share removed. Its files were not touched.');
    }

    /**
     * Regenerate the daemon configs and set the folder permissions again
     * without changing any share, e.g. after installing Samba, fixing the sudo
     * rules or copying files into a share by other means.
     */
    public function apply()
    {
        return $this->applied('Share configuration and folder permissions written.', Share::orderBy('name')->get(), force: true);
    }

    /**
     * @param  iterable<Share>  $grant  shares whose folders need their permissions set
     */
    private function applied(string $message, iterable $grant = [], bool $force = false)
    {
        $problems = array_values(array_filter([
            ...collect($grant)->map(fn (Share $share) => $this->access->grant($share)),
            ...$this->writer->apply($force),
        ]));

        $redirect = redirect()->route('shares.list');

        return $problems
            ? $redirect->with('success', "{$message} But not everything could be applied.")->withErrors($problems, 'apply')
            : $redirect->with('success', $message);
    }

    /**
     * Validate the share form. Everything here ends up verbatim in smb.conf,
     * /etc/exports or minidlna.conf, so each field is limited to characters that can't end
     * a line, start a new option or trigger Samba's % substitutions.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Share $share = null): array
    {
        $validated = $request->validate([
            'name' => [
                'required', 'string', 'max:80',
                'regex:/^[\p{L}\p{N}][\p{L}\p{N} _.\-]*$/uD',
                function (string $attribute, mixed $value, Closure $fail) use ($share) {
                    if (in_array(mb_strtolower($value), self::RESERVED_NAMES, true)) {
                        $fail('That share name is reserved by Samba.');
                    }

                    // Samba share names are case-insensitive.
                    $clash = Share::whereRaw('lower(name) = ?', [mb_strtolower($value)])
                        ->when($share, fn ($query) => $query->whereKeyNot($share->getKey()))
                        ->exists();

                    if ($clash) {
                        $fail('A share with that name already exists.');
                    }
                },
            ],
            'path' => ['required', 'string', 'max:1024', $this->pathRule()],
            'comment' => ['nullable', 'string', 'max:255', 'regex:/^[\p{L}\p{N}\p{Zs}_.,:!?()\'&+\/\-]*$/uD'],
            'protocol' => ['required', 'string', Rule::in(array_keys(Share::PROTOCOLS))],
            'read_only' => 'nullable|boolean',
            // Options of the protocols that weren't chosen are dropped.
            'smb_guest' => 'exclude_unless:protocol,smb|nullable|boolean',
            'smb_valid_users' => ['exclude_unless:protocol,smb', 'nullable', 'string', 'max:255', $this->listRule('/^@?[A-Za-z0-9_][A-Za-z0-9_.\-]*\$?$/D', 'user or @group')],
            'nfs_clients' => ['exclude_unless:protocol,nfs', 'required', 'string', 'max:255', $this->listRule('/^(@[A-Za-z0-9_.\-]+|[A-Za-z0-9.:*?\-]+(\/\d{1,3})?)$/D', 'host, IP address or network')],
        ], [
            'name.regex' => 'The share name may only contain letters, numbers, spaces, dots, dashes and underscores, and must start with a letter or number.',
            'comment.regex' => 'The comment contains characters that are not allowed in a share description.',
            'protocol.*' => 'Choose one of SMB, NFS or DLNA.',
            'nfs_clients.required' => 'List at least one host or network allowed to mount the NFS export.',
        ], [
            'nfs_clients' => 'NFS clients',
            'smb_valid_users' => 'SMB users',
        ]);

        $validated['path'] = realpath($validated['path']);

        $protocol = $validated['protocol'];
        unset($validated['protocol']);

        foreach (array_keys(Share::PROTOCOLS) as $key) {
            $validated["{$key}_enabled"] = $key === $protocol;
        }

        // DLNA can't write.
        $validated['read_only'] = $protocol === 'dlna' || ($validated['read_only'] ?? false);
        $validated['smb_guest'] = (bool) ($validated['smb_guest'] ?? false);

        $validated['smb_valid_users'] = implode(', ', Share::splitList($validated['smb_valid_users'] ?? null)) ?: null;
        $validated['nfs_clients'] = implode(', ', Share::splitList($validated['nfs_clients'] ?? null)) ?: null;

        return $validated;
    }

    /**
     * The path must be an existing directory inside one of the configured
     * storage roots once symlinks and ".." are resolved.
     */
    private function pathRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $real = realpath($value);

            if ($real === false || ! is_dir($real)) {
                $fail('The path must be an existing directory.');

                return;
            }

            if (! preg_match('#^/[\p{L}\p{N} _.\-/]*$#uD', $real)) {
                $fail('The path may only contain letters, numbers, spaces, dots, dashes, underscores and slashes.');

                return;
            }

            $inside = collect(config('kellari.storage_roots'))
                ->map(fn (string $root) => realpath($root))
                ->filter()
                ->contains(fn (string $root) => $real === $root || str_starts_with($real, rtrim($root, '/').'/'));

            if (! $inside) {
                $fail('The path must be inside one of the storage roots: '.implode(', ', config('kellari.storage_roots')).'.');
            }
        };
    }

    /**
     * Every comma- or space-separated entry of the field must match $pattern.
     */
    private function listRule(string $pattern, string $what): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($pattern, $what) {
            foreach (Share::splitList($value) as $entry) {
                if (! preg_match($pattern, $entry)) {
                    $fail("\"{$entry}\" is not a valid {$what}.");

                    return;
                }
            }
        };
    }
}
