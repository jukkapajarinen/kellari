<?php

namespace App\Http\Controllers;

use App\Nas\Share;
use App\Services\ActionLog;
use App\Services\ShareAccess;
use App\Services\Shares;
use App\Services\ShareStatus;
use App\Services\StorageInspector;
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

    public function __construct(private Shares $shares, private ShareAccess $access, private ShareStatus $status, private StorageInspector $storage)
    {
    }

    /**
     * Display the share list along with the add-share form.
     */
    public function list()
    {
        $shares = $this->shares->all();

        return view('shares', [
            'shares' => $shares,
            'setupProblems' => collect(Share::PROTOCOLS)->map(fn (string $label, string $protocol) => $this->status->setup($protocol)),
            'storageRoots' => config('kellari.storage_roots'),
        ]);
    }

    /**
     * Add a share to the configuration of its service.
     */
    public function store(Request $request)
    {
        $share = $this->validated($request);

        return $this->changed('Share added.', "Added share {$this->describe($share)}", fn (Collection $shares) => $shares->push($share), [$share], $share);
    }

    public function update(Request $request, string $share)
    {
        $old = $this->find($share);
        $new = $this->validated($request, $old);

        // Going through a full folder takes a while, so only when it can matter.
        $grant = $new->path !== $old->path || ($new->protocol === 'dlna' && $old->protocol !== 'dlna')
            || ($new->protocol === 'sftp' && [$new->protocol, $new->sftp_users, $new->read_only] !== [$old->protocol, $old->sftp_users, $old->read_only]);

        $changes = ActionLog::changes($old->toArray(), $new->toArray(), [
            'name' => 'name',
            'path' => 'folder',
            'protocol' => 'protocol',
            'comment' => 'comment',
            'read_only' => 'read-only',
            'smb_guest' => 'guests',
            'smb_valid_users' => 'users',
            'nfs_clients' => 'clients',
            'dlna_media' => 'media',
            'sftp_users' => 'SFTP users',
        ]);

        return $this->changed(
            'Share updated.',
            $changes ? "Edited share {$old->name} ({$changes})" : "Saved share {$old->name} without changes",
            fn (Collection $shares) => $shares->map(fn (Share $other) => $other->id === $old->id ? $new : $other),
            $grant ? [$new] : [],
            $new,
        );
    }

    /**
     * Stop sharing a folder. The files in it are left untouched.
     */
    public function destroy(string $share)
    {
        $old = $this->find($share);

        return $this->changed('Share removed. Its files were not touched.', "Removed share {$this->describe($old)}", fn (Collection $shares) => $shares->reject(fn (Share $other) => $other->id === $old->id));
    }

    /**
     * Write the configuration files and set the folder permissions again
     * without changing any share, e.g. after installing Samba, fixing the sudo
     * rules or copying files into a share by other means.
     */
    public function apply()
    {
        return $this->changed('Share configuration and folder permissions written.', 'Re-applied the share configuration', fn (Collection $shares) => $shares, $this->shares->managed(), force: true);
    }

    /**
     * Only Kellari's own shares can be changed.
     */
    private function find(string $id): Share
    {
        return $this->shares->managed()->firstWhere('id', $id) ?? abort(404);
    }

    private function describe(Share $share): string
    {
        return "{$share->name} (".Share::PROTOCOLS[$share->protocol].", {$share->path})";
    }

    /**
     * @param  string  $action  for the log
     * @param  callable(Collection<int, Share>): Collection<int, Share>  $change
     * @param  iterable<Share>  $grant  shares whose folders need their permissions set
     * @param  Share|null  $check  the share that should work now
     */
    private function changed(string $message, string $action, callable $change, iterable $grant = [], ?Share $check = null, bool $force = false)
    {
        $redirect = redirect()->route('shares.list');

        try {
            $problems = $this->shares->change($change, $force);
        } catch (RuntimeException $e) {
            ActionLog::record("{$action}: failed, nothing was saved", failed: true);

            return $redirect->withInput()->withErrors(["Nothing was saved: {$e->getMessage()}"], 'apply');
        }

        $problems = array_values(array_filter([
            ...collect($grant)->map(fn (Share $share) => $this->access->grant($share)),
            ...$problems,
            // Only now it shows whether the service took the share.
            $check ? $this->shares->managed()->firstWhere('id', $check->id)?->problem : null,
        ]));

        ActionLog::record($problems ? "{$action}: saved, but not everything could be applied" : $action, failed: (bool) $problems);

        return $problems
            ? $redirect->with('success', "{$message} But something still needs fixing.")->withErrors($problems, 'apply')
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
            'path' => ['required', 'string', 'max:1024', $this->pathRule($request, $share)],
            'comment' => ['nullable', 'string', 'max:255', 'regex:/^[\p{L}\p{N}\p{Zs}_.,:!?()\'&+\/\-]*$/uD'],
            'protocol' => ['required', 'string', Rule::in(array_keys(Share::PROTOCOLS))],
            'read_only' => 'nullable|boolean',
            // Options of the protocols that weren't chosen are dropped.
            'smb_guest' => 'exclude_unless:protocol,smb|nullable|boolean',
            'smb_valid_users' => ['exclude_unless:protocol,smb', 'nullable', 'string', 'max:255', $this->listRule('/^@?[A-Za-z0-9_][A-Za-z0-9_.\-]*\$?$/D', 'user or @group'), $this->accountRule($request)],
            'nfs_clients' => ['exclude_unless:protocol,nfs', 'required', 'string', 'max:255', $this->listRule('/^(@[A-Za-z0-9_.\-]+|[A-Za-z0-9.:*?\-]+(\/\d{1,3})?)$/D', 'host, IP address or network'), $this->addressRule()],
            'dlna_media' => 'exclude_unless:protocol,dlna|nullable|array',
            'sftp_users' => ['exclude_unless:protocol,sftp', 'nullable', 'string', 'max:255', $this->listRule('/^[A-Za-z0-9_][A-Za-z0-9_.\-]*$/D', 'user'), $this->personRule()],
            'dlna_media.*' => ['exclude_unless:protocol,dlna', Rule::in(array_keys(Share::MEDIA))],
        ], [
            'name.regex' => 'The share name may only contain letters, numbers, spaces, dots, dashes and underscores, and must start with a letter or number.',
            'comment.regex' => 'The comment contains characters that are not allowed in a share description.',
            'protocol.*' => 'Choose one of SMB, NFS, DLNA or SFTP.',
            'nfs_clients.required' => 'List at least one host or network allowed to mount the NFS export.',
        ], [
            'nfs_clients' => 'NFS clients',
            'smb_valid_users' => 'SMB users',
            'sftp_users' => 'SFTP users',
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
            sftp_users: implode(', ', array_unique(Share::splitList($validated['sftp_users'] ?? null))) ?: null,
            // All kinds is the same as no choice.
            dlna_media: count($media = array_intersect(array_keys(Share::MEDIA), $validated['dlna_media'] ?? [])) < count(Share::MEDIA) ? implode('', $media) ?: null : null,
        );
    }

    /**
     * The path must be an existing directory inside one of the configured
     * storage roots once symlinks and ".." are resolved.
     */
    private function pathRule(Request $request, ?Share $share): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($request, $share) {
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

                return;
            }

            $protocol = $request->input('protocol');
            $others = $this->shares->all()->filter(fn (Share $other) => $other->id !== $share?->id && $other->protocol === $protocol && realpath($other->path) === $real);

            // These two know a share by its folder only, so the second would replace the first or do nothing.
            if (($protocol === 'nfs' && $others->isNotEmpty()) || ($protocol === 'dlna' && $others->contains('managed', true))) {
                $fail('That folder is already in the '.Share::PROTOCOLS[$protocol]." share {$others->first()->name}.");

                return;
            }

            // Otherwise the empty mount point would be shared, and files end up on the system disk.
            if ($real !== $share?->path && ! ((new Share('', $real, 'smb'))->findVolume($this->storage->volumes())?->present ?? true)) {
                $fail('The drive of that folder is not mounted.');
            }
        };
    }

    /**
     * A misspelled user would lock everybody out without a word from Samba.
     */
    private function accountRule(Request $request): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($request) {
            if ($request->boolean('smb_guest') && Share::splitList($value)) {
                $fail('Choose either guests or certain users: with a list of users, Samba turns guests away.');

                return;
            }

            foreach (Share::splitList($value) as $name) {
                if (str_starts_with($name, '@') ? ! posix_getgrnam(substr($name, 1)) : ! posix_getpwnam($name)) {
                    $fail(str_starts_with($name, '@') ? 'There is no group '.substr($name, 1).' on this machine.' : "There is no user {$name} on this machine.");

                    return;
                }
            }
        };
    }

    /**
     * SFTP is for the accounts of people, not for root or the system's own.
     * deploy/kellari-sftp checks the same.
     */
    private function personRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            foreach (Share::splitList($value) as $name) {
                $account = posix_getpwnam($name);

                if (! $account || $account['uid'] < 1000 || $account['uid'] >= 60000) {
                    $fail($account ? "{$name} is not a user for people." : "There is no user {$name} on this machine.");

                    return;
                }
            }
        };
    }

    /**
     * What looks like an IP address has to be one, or NFS skips the share.
     */
    private function addressRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            foreach (Share::splitList($value) as $client) {
                [$address, $bits] = [...explode('/', $client, 2), null];
                $v6 = str_contains($address, ':');

                if (! $v6 && ! preg_match('/^[\d.]+$/D', $address) && $bits === null) {
                    continue;
                }

                if (! filter_var($address, FILTER_VALIDATE_IP) || (int) $bits > ($v6 ? 128 : 32)) {
                    $fail("\"{$client}\" is not a valid IP address or network.");

                    return;
                }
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
