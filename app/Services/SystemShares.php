<?php

namespace App\Services;

use App\Nas\Share;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Process;

/**
 * Finds the shares that were set up on this machine without Kellari. They are
 * only shown; Kellari never changes them.
 *
 * Left out are shares outside the storage roots (such as Samba's printers) and
 * those whose folder doesn't exist.
 */
class SystemShares
{
    /**
     * Samba's shares with all their settings by lower-case name, and its
     * global settings, from the last read().
     *
     * @var array<string, array<string, string>>
     */
    public private(set) array $samba = [];

    /**
     * @var array<string, string>
     */
    public private(set) array $sambaGlobals = [];

    /**
     * @param  Collection<int, Share>  $managed  Kellari's own, which Samba lists as well
     * @return Collection<int, Share>
     */
    public function read(Collection $managed): Collection
    {
        $own = $managed->where('protocol', 'smb')->map(fn (Share $share) => mb_strtolower($share->name));

        return $this->samba()->reject(fn (Share $share) => $own->contains(mb_strtolower($share->name)))
            ->concat($this->nfs())
            ->concat($this->dlna())
            ->filter(fn (Share $share) => is_dir($share->path) && self::insideRoots($share->path))
            ->unique('id')
            ->values();
    }

    /**
     * Whether a path is in one of the storage roots once links and ".." are resolved.
     */
    public static function insideRoots(string $path): bool
    {
        $real = realpath($path);

        return $real !== false && collect(config('kellari.storage_roots'))
            ->map(fn (string $root) => realpath($root))
            ->filter()
            ->contains(fn (string $root) => $real === $root || str_starts_with($real, rtrim($root, '/').'/'));
    }

    /**
     * testparm prints smb.conf the way Samba understands it. With -v the global
     * section has every setting, and those are the defaults of the shares.
     *
     * @return Collection<int, Share>
     */
    private function samba(): Collection
    {
        $sections = [];
        $section = null;

        foreach (explode("\n", Process::run(['testparm', '-s', '-v'])->output()) as $line) {
            if (preg_match('/^\[(.+)\]\s*$/', $line, $match)) {
                $section = $match[1];
                $sections[$section] = [];
            } elseif ($section !== null && preg_match('/^\s+([^=]+?)\s*=\s*(.*?)\s*$/', $line, $match)) {
                $sections[$section][mb_strtolower($match[1])] = $match[2];
            }
        }

        $this->sambaGlobals = $sections['global'] ?? [];
        unset($sections['global']);
        $sections = array_map(fn (array $options) => $options + $this->sambaGlobals, $sections);
        $this->samba = array_change_key_case($sections);

        return collect($sections)
            ->filter(fn (array $options) => ($options['path'] ?? '') !== '' && ($options['available'] ?? 'Yes') === 'Yes')
            ->map(fn (array $options, string $name) => new Share(
                name: $name,
                path: $options['path'],
                protocol: 'smb',
                comment: ($options['comment'] ?? '') ?: null,
                read_only: ($options['read only'] ?? 'Yes') === 'Yes',
                smb_guest: ($options['guest ok'] ?? 'No') === 'Yes',
                smb_valid_users: implode(', ', Share::splitList($options['valid users'] ?? null)) ?: null,
                managed: false,
            ))
            ->values();
    }

    /**
     * Whether smb.conf, or a file it includes, includes the one Kellari writes.
     */
    public function loadsSambaFile(string $file = '/etc/samba/smb.conf', int $depth = 0): bool
    {
        preg_match_all('/^[ \t]*include[ \t]*=[ \t]*(.+?)[ \t]*$/mi', $this->contents($file), $matches);

        return collect($matches[1])->contains(fn (string $path) => $path === config('kellari.samba.config_path')
            || ($depth < 3 && $this->loadsSambaFile($path, $depth + 1)));
    }

    /**
     * @return Collection<int, Share>
     */
    private function nfs(): Collection
    {
        $own = realpath(config('kellari.nfs.exports_path'));

        return collect(['/etc/exports', ...(glob('/etc/exports.d/*.exports') ?: [])])
            ->reject(fn (string $file) => $own !== false && realpath($file) === $own)
            ->flatMap(fn (string $file) => explode("\n", str_replace("\\\n", ' ', $this->contents($file))))
            ->map(function (string $line) {
                // A folder, in quotes if it has spaces, and then host(options) for each host.
                if (! preg_match('~^\s*(?:"(/[^"]*)"|(/\S*))\s*(.*)$~', preg_replace('/(^|\s)#.*$/', '', $line), $match)) {
                    return null;
                }

                $path = stripcslashes($match[1] ?: $match[2]);

                return new Share(
                    name: basename($path) ?: '/',
                    path: $path,
                    protocol: 'nfs',
                    read_only: ! preg_match('/[(,]rw[,)]/', $match[3]),
                    nfs_clients: implode(', ', Share::splitList(preg_replace('/\([^)]*\)/', ' ', $match[3]))) ?: '*',
                    managed: false,
                );
            })
            ->filter()
            ->values();
    }

    /**
     * @return Collection<int, Share>
     */
    private function dlna(): Collection
    {
        // With this file installed minidlna uses Kellari's configuration instead.
        if (file_exists('/etc/systemd/system/minidlna.service.d/kellari.conf')) {
            return collect();
        }

        // The kinds of media can come before the folder: "media_dir=PV,/srv/photos".
        preg_match_all('~^[ \t]*media_dir[ \t]*=[ \t]*(?:([APV]+),)?(/.*?)[ \t]*$~m', $this->contents('/etc/minidlna.conf'), $matches, PREG_SET_ORDER);

        return collect($matches)->map(fn (array $match) => new Share(
            name: basename($match[2]) ?: '/',
            path: $match[2],
            protocol: 'dlna',
            read_only: true,
            dlna_media: $match[1] ?: null,
            managed: false,
        ));
    }

    private function contents(string $file): string
    {
        return is_readable($file) ? (string) file_get_contents($file) : '';
    }
}
