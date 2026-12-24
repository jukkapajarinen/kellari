<?php

namespace App\Services;

use App\Nas\Share;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;

/**
 * Finds out whether a share can really be used. Writing it down isn't enough:
 * the service has to be installed, running, and set up to load Kellari's file.
 */
class ShareStatus
{
    private const UNITS = ['smb' => 'smbd', 'nfs' => 'nfs-server', 'dlna' => 'minidlna', 'sftp' => 'kellari-sftp'];

    /**
     * @param  string  $root  where the system's files are
     */
    public function __construct(private SystemShares $system, private string $root = '')
    {
    }

    /**
     * What keeps a share from working, or null. Shares::all() must have read
     * the shares before.
     */
    public function problem(Share $share): ?string
    {
        if (! is_dir($share->path)) {
            return 'Folder not found';
        }

        // The development container has no file servers.
        if ($this->container()) {
            return null;
        }

        if ($share->managed && $problem = $this->setup($share->protocol) ?? $this->own($share)) {
            return $problem;
        }

        if ($share->protocol === 'smb' && $share->smb_guest && mb_strtolower($this->system->sambaGlobals['map to guest'] ?? '') === 'never') {
            return 'Samba turns guests away. Add "map to guest = Bad User" to [global] in /etc/samba/smb.conf.';
        }

        $state = $this->states()[$share->protocol] ?? null;

        return in_array($state, ['inactive', 'failed'], true)
            ? Share::PROTOCOLS[$share->protocol]." is not running ({$state}). See: systemctl status ".self::UNITS[$share->protocol]
            : null;
    }

    /**
     * Why no share made in Kellari can work over this protocol, or null.
     */
    public function setup(string $protocol): ?string
    {
        if ($this->container()) {
            return null;
        }

        $user = config('kellari.user');

        return match (true) {
            ! is_file($this->root.['smb' => '/usr/sbin/smbd', 'nfs' => '/usr/sbin/exportfs', 'dlna' => '/usr/sbin/minidlnad', 'sftp' => '/usr/sbin/sshd'][$protocol]) => ['smb' => 'Samba', 'nfs' => 'The NFS server', 'dlna' => 'minidlna', 'sftp' => 'The SSH server'][$protocol].' is not installed',
            ! posix_getpwnam($user) => "The user {$user} doesn't exist. Set KELLARI_USER in .env.",
            $protocol === 'smb' && ! $this->system->loadsSambaFile() => "Samba doesn't load Kellari's shares yet. Add deploy/smb.conf.snippet to the end of /etc/samba/smb.conf.",
            $protocol === 'nfs' && ! $this->loadsExports() => "NFS doesn't load Kellari's shares yet. Link them to /etc/exports.d, see README.md.",
            $protocol === 'dlna' && ! is_file("{$this->root}/etc/systemd/system/minidlna.service.d/kellari.conf") => "minidlna doesn't use Kellari's shares yet. Install deploy/minidlna-override.conf, see README.md.",
            $protocol === 'sftp' && ! is_file("{$this->root}/etc/systemd/system/kellari-sftp.service") => "Kellari's SFTP server is not installed yet, see README.md.",
            default => null,
        };
    }

    /**
     * Services are asked again after a change.
     */
    public function refresh(): void
    {
        Cache::forget('share-services');
    }

    /**
     * Whether the service has this one of Kellari's shares.
     */
    private function own(Share $share): ?string
    {
        $loaded = match ($share->protocol) {
            'smb' => ($this->system->samba[mb_strtolower($share->name)]['path'] ?? null) === $share->path,
            'dlna' => preg_match('~^media_dir=(?:[AVP]+,)?'.preg_quote($share->path, '~').'$~m', (string) @file_get_contents(config('kellari.dlna.config_path'))) === 1,
            default => true,
        };

        return $loaded ? null : Share::PROTOCOLS[$share->protocol]." doesn't have this share. Press Re-apply Config.";
    }

    private function loadsExports(): bool
    {
        $own = realpath(config('kellari.nfs.exports_path'));

        return $own !== false && collect(glob("{$this->root}/etc/exports.d/*.exports") ?: [])->contains(fn (string $file) => realpath($file) === $own);
    }

    /**
     * @return array<string, string> state per protocol, empty when systemd can't be asked
     */
    private function states(): array
    {
        return Cache::remember('share-services', 30, function () {
            // Fails when one of them isn't active, but still prints them all.
            $states = array_filter(explode("\n", trim(Process::timeout(10)->run(['systemctl', 'is-active', ...array_values(self::UNITS)])->output())));

            return count($states) === count(self::UNITS) ? array_combine(array_keys(self::UNITS), $states) : [];
        });
    }

    private function container(): bool
    {
        return file_exists('/.dockerenv');
    }
}
