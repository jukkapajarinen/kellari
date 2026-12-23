<?php

namespace App\Http\Controllers;

use App\Nas\Share;
use App\Services\ShareAccess;
use App\Services\Shares;
use App\Services\SystemShares;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use RuntimeException;

class ShareController
{
    /**
     * Samba section names that already mean something to smbd.
     */
    private const RESERVED_NAMES = ['global', 'homes', 'printers', 'print$', 'ipc$'];

    public function __construct(private Shares $shares, private ShareAccess $access)
    {
    }

    /**
     * Display the share list along with the add-share form.
     */
    public function list()
    {
        return view('shares', [
            'shares' => $this->shares->all(),
            'storageRoots' => config('kellari.storage_roots'),
        ]);
    }

    /**
     * Add a share to the configuration of its service.
     */
    public function store(Request $request)
    {
        $share = $this->validated($request);

        return $this->changed('Share added.', fn (Collection $shares) => $shares->push($share), [$share]);
    }

    public function update(Request $request, string $share)
    {
        $old = $this->find($share);
        $new = $this->validated($request, $old);

        // Going through a full folder takes a while, so only when it can matter.
        $grant = $new->path !== $old->path || ($new->protocol === 'dlna' && $old->protocol !== 'dlna');

        return $this->changed(
            'Share updated.',
            fn (Collection $shares) => $shares->map(fn (Share $other) => $other->id === $old->id ? $new : $other),
            $grant ? [$new] : [],
        );
    }

    /**
     * Stop sharing a folder. The files in it are left untouched.
     */
    public function destroy(string $share)
    {
        $old = $this->find($share);

        return $this->changed('Share removed. Its files were not touched.', fn (Collection $shares) => $shares->reject(fn (Share $other) => $other->id === $old->id));
    }

    /**
     * Write the configuration files and set the folder permissions again
     * without changing any share, e.g. after installing Samba, fixing the sudo
     * rules or copying files into a share by other means.
     */
    public function apply()
    {
        return $this->changed('Share configuration and folder permissions written.', fn (Collection $shares) => $shares, $this->shares->managed(), force: true);
    }

    /**
     * Only Kellari's own shares can be changed.
     */
    private function find(string $id): Share
    {
        return $this->shares->managed()->firstWhere('id', $id) ?? abort(404);
    }

    /**
     * @param  callable(Collection<int, Share>): Collection<int, Share>  $change
     * @param  iterable<Share>  $grant  shares whose folders need their permissions set
     */
    private function changed(string $message, callable $change, iterable $grant = [], bool $force = false)
    {
        $redirect = redirect()->route('shares.list');

        try {
            $problems = $this->shares->change($change, $force);
        } catch (RuntimeException $e) {
            return $redirect->withInput()->withErrors(["Nothing was saved: {$e->getMessage()}"], 'apply');
        }

        $problems = array_values(array_filter([
            ...collect($grant)->map(fn (Share $share) => $this->access->grant($share)),
            ...$problems,
        ]));

        return $problems
            ? $redirect->with('success', "{$message} But not everything could be applied.")->withErrors($problems, 'apply')
            : $redirect->with('success', $message);
    }

    /**
     * Validate the share form. Everything here ends up verbatim in smb.conf,
     * /etc/exports or minidlna.conf, so each field is limited to characters that can't end
     * a line, start a new option or trigger Samba's % substitutions.
     */
    private function validated(Request $request, ?Share $share = null): Share
    {
        $validated = $request->validate([
            'name' => [
                'required', 'string', 'max:80',
                'regex:/^[\p{L}\p{N}][\p{L}\p{N} _.\-]*$/uD',
                function (string $attribute, mixed $value, Closure $fail) use ($share) {
                    if (in_array(mb_strtolower($value), self::RESERVED_NAMES, true)) {
                        $fail('That share name is reserved by Samba.');
                    }

                    // Samba share names are case-insensitive. A Samba share that Kellari
                    // didn't make counts too: a second one with its name would replace it.
                    $clash = $this->shares->all()->contains(fn (Share $other) => $other->id !== $share?->id
                        && ($other->managed || $other->protocol === 'smb')
                        && mb_strtolower($other->name) === mb_strtolower($value));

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

        $protocol = $validated['protocol'];

        return new Share(
            name: $validated['name'],
            path: realpath($validated['path']),
            protocol: $protocol,
            comment: $validated['comment'] ?? null,
            // DLNA can't write.
            read_only: $protocol === 'dlna' || ($validated['read_only'] ?? false),
            smb_guest: (bool) ($validated['smb_guest'] ?? false),
            smb_valid_users: implode(', ', Share::splitList($validated['smb_valid_users'] ?? null)) ?: null,
            nfs_clients: implode(', ', Share::splitList($validated['nfs_clients'] ?? null)) ?: null,
        );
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

            if (! SystemShares::insideRoots($real)) {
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
