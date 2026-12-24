<?php

namespace App\Services;

use App\Support\Version;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Process;

/**
 * What this machine is, how it is doing and who has an account on it. Read
 * from the system each time, without root rights.
 */
class SystemInfo
{
    /**
     * Services that matter to a NAS, those that are installed get listed.
     */
    private const SERVICES = [
        'smbd.service' => 'Samba (SMB)',
        'nfs-server.service' => 'NFS',
        'minidlna.service' => 'DLNA (minidlna)',
        'proftpd.service' => 'FTP (proftpd)',
        'vsftpd.service' => 'FTP (vsftpd)',
        'kellari-sftp.service' => 'SFTP (Kellari)',
        'ssh.service' => 'SSH',
        'nginx.service' => 'Web server',
        'mdmonitor.service' => 'RAID monitor',
        'kellari-scheduler.timer' => 'Kellari scheduler',
    ];

    /**
     * @param  string  $root  where the system's files are
     */
    public function __construct(private string $root = '')
    {
    }

    /**
     * Label => value, without what this machine doesn't tell.
     *
     * @return array<string, string>
     */
    public function facts(): array
    {
        $cpu = $this->read('/proc/cpuinfo');
        $cores = $this->cores();
        $uptime = (int) $this->read('/proc/uptime');

        return array_filter([
            'Name' => gethostname() ?: '',
            'Model' => $this->read('/proc/device-tree/model') ?: $this->read('/sys/class/dmi/id/product_name'),
            'System' => Version::os("{$this->root}/etc/os-release"),
            'Kernel' => php_uname('r').' ('.php_uname('m').')',
            'Processor' => (preg_match('/^model name\s*:\s*(.+)$/m', $cpu, $match) ? $match[1] : '').($cores > 1 ? " ({$cores} cores)" : ''),
            'Address' => implode(', ', $this->addresses()),
            'Running for' => $uptime ? now()->subSeconds($uptime)->diffForHumans(['parts' => 2, 'syntax' => CarbonInterface::DIFF_ABSOLUTE]) : '',
            'PHP' => PHP_VERSION,
        ]);
    }

    /**
     * Bars: how much of something is in use. Bytes are floats, because PHP
     * integers end at 2 GB on 32-bit machines.
     *
     * @return array{load: array{percent: float, averages: string, cores: int}|null, memory: array{total: float, free: float, percent: float}|null, swap: array{total: float, free: float, percent: float}|null}
     */
    public function usage(): array
    {
        preg_match_all('/^(\w+):\s+(\d+) kB$/m', $this->read('/proc/meminfo'), $matches);
        $memory = array_map(fn (string $kilobytes) => (float) $kilobytes * 1024, array_combine($matches[1], $matches[2]));
        $use = fn (?float $total, ?float $free) => $total && $free !== null ? ['total' => $total, 'free' => $free, 'percent' => ($total - $free) / $total * 100] : null;
        $load = array_slice(explode(' ', $this->read('/proc/loadavg')), 0, 3);

        return [
            'load' => count($load) === 3 ? ['percent' => (float) $load[0] / $this->cores() * 100, 'averages' => implode(', ', $load), 'cores' => $this->cores()] : null,
            'memory' => $use($memory['MemTotal'] ?? null, $memory['MemAvailable'] ?? null),
            'swap' => $use($memory['SwapTotal'] ?? null, $memory['SwapFree'] ?? null),
        ];
    }

    /**
     * Temperature of the processor in °C, the highest if there are several.
     */
    public function temperature(): ?float
    {
        $values = array_filter(array_map(fn (string $file) => (float) @file_get_contents($file) / 1000, glob("{$this->root}/sys/class/thermal/thermal_zone*/temp") ?: []), fn (float $value) => $value > 0);

        return $values ? max($values) : null;
    }

    /**
     * @return array<int, int> speed of each fan in turns per minute
     */
    public function fans(): array
    {
        $values = array_map(fn (string $file) => @file_get_contents($file), glob("{$this->root}/sys/class/hwmon/hwmon*/fan*_input") ?: []);

        return array_values(array_map('intval', array_filter($values, fn (string|false $value) => $value !== false && trim($value) !== '')));
    }

    /**
     * Software RAID arrays from /proc/mdstat.
     *
     * @return array<int, array{name: string, level: string, drives: string, state: string, tone: string}>
     */
    public function arrays(): array
    {
        preg_match_all('/^(md\S*) : (\w+)(?: \([\w-]+\))?(?: (raid\d+|linear))? (.+)\n(.*(?:\n[ \t]+.*)*)/m', $this->read('/proc/mdstat'), $matches, PREG_SET_ORDER);

        return array_map(function (array $match) {
            [, $name, $active, $level, $drives, $details] = $match;
            // "[3/2] [UU_]": three drives wanted, two there.
            $missing = preg_match('~\[(\d+)/(\d+)\]~', $details, $count) ? (int) $count[1] - (int) $count[2] : 0;
            $progress = preg_match('/(recovery|resync|reshape|check)\s*=\s*([\d.]+)%/', $details, $step)
                ? ['recovery' => 'rebuilding', 'resync' => 'syncing', 'reshape' => 'reshaping', 'check' => 'checking'][$step[1]]." {$step[2]}%" : null;

            [$state, $tone] = match (true) {
                $active !== 'active' => ['Not running', 'bad'],
                $missing > 0 => ["{$missing} ".($missing === 1 ? 'drive' : 'drives').' missing'.($progress ? ", {$progress}" : ''), 'bad'],
                str_contains($drives, '(F)') => ['Has a failed drive', 'bad'],
                $progress !== null => [ucfirst($progress), 'warn'],
                default => ['Healthy', 'ok'],
            };

            return [
                'name' => $name,
                'level' => preg_replace('/^raid/', 'RAID ', $level),
                'drives' => collect(preg_split('/\s+/', trim($drives)))
                    ->map(fn (string $drive) => preg_replace('/\[\d+\].*$/', '', $drive).(str_contains($drive, '(S)') ? ' (spare)' : (str_contains($drive, '(F)') ? ' (failed)' : '')))
                    ->sort()->implode(', '),
                'state' => $state,
                'tone' => $tone,
            ];
        }, $matches);
    }

    /**
     * The installed ones of SERVICES, empty when systemd can't be asked.
     *
     * @return array<int, array{name: string, unit: string, state: string, tone: string}>
     */
    public function services(): array
    {
        $output = Process::timeout(10)->run(['systemctl', 'show', '-p', 'Id,LoadState,ActiveState,UnitFileState,Result', ...array_keys(self::SERVICES)])->output();

        return collect(preg_split('/\n\s*\n/', trim($output)))
            ->map(function (string $block) {
                preg_match_all('/^(\w+)=(.*)$/m', $block, $matches);

                return array_combine($matches[1], $matches[2]);
            })
            ->filter(fn (array $unit) => ($unit['LoadState'] ?? '') === 'loaded' && isset(self::SERVICES[$unit['Id'] ?? '']))
            ->map(function (array $unit) {
                [$state, $tone] = match (true) {
                    in_array($unit['ActiveState'], ['active', 'reloading'], true) => ['Running', 'ok'],
                    $unit['ActiveState'] === 'activating' => ['Starting', 'warn'],
                    $unit['ActiveState'] === 'failed' => ['Failed', 'bad'],
                    // SFTP and DLNA stay off by themselves while no share needs them.
                    $unit['Id'] === 'kellari-sftp.service' || ($unit['Result'] ?? '') === 'exec-condition' => ['Off', 'dim'],
                    // Not running, though it should start with the machine.
                    ($unit['UnitFileState'] ?? '') === 'enabled' => ['Stopped', 'warn'],
                    default => ['Off', 'dim'],
                };

                return ['name' => self::SERVICES[$unit['Id']], 'unit' => $unit['Id'], 'state' => $state, 'tone' => $tone];
            })
            ->values()
            ->all();
    }

    /**
     * People's accounts, without those that belong to the system's own programs.
     *
     * @return array<int, array{name: string, full_name: string, groups: string, home: string, kellari: bool, shell: bool, files: bool}>
     */
    public function users(): array
    {
        $groups = collect($this->lines('/etc/group'))->map(fn (string $line) => explode(':', $line))->filter(fn (array $group) => count($group) === 4);

        return collect($this->lines('/etc/passwd'))
            ->map(fn (string $line) => explode(':', $line))
            // Debian gives accounts of people these IDs.
            ->filter(fn (array $user) => count($user) === 7 && $user[2] >= 1000 && $user[2] < 60000)
            ->map(function (array $user) use ($groups) {
                [$name, , , $gid, $comment, $home, $shell] = $user;
                $own = $groups->filter(fn (array $group) => $group[2] === $gid || in_array($name, explode(',', $group[3]), true))->pluck(0);

                return [
                    'name' => $name,
                    'full_name' => explode(',', $comment)[0],
                    'groups' => $own->sort()->implode(', '),
                    'home' => $home,
                    'kellari' => $own->contains(config('kellari.login.group')),
                    'shell' => ! preg_match('~/(nologin|false)$~', $shell),
                    'files' => $name === config('kellari.user'),
                ];
            })
            ->sortBy('name')
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function addresses(): array
    {
        return collect(net_get_interfaces() ?: [])
            ->filter(fn (array $interface, string $name) => $interface['up'] && ! preg_match('/^(lo$|docker|br-|veth|virbr)/', $name))
            ->flatMap(fn (array $interface) => array_column($interface['unicast'] ?? [], 'address'))
            // Link-local ones are of no use to anybody.
            ->reject(fn (string $address) => str_starts_with($address, 'fe80:'))
            // The long IPv6 ones only when there is nothing shorter.
            ->groupBy(fn (string $address) => str_contains($address, ':') ? 6 : 4)
            ->sortKeys()
            ->first(default: collect())
            ->all();
    }

    private function cores(): int
    {
        return max(1, preg_match_all('/^processor\s*:/m', $this->read('/proc/cpuinfo')));
    }

    /**
     * @return array<int, string>
     */
    private function lines(string $file): array
    {
        return array_filter(explode("\n", $this->read($file)));
    }

    private function read(string $file): string
    {
        // Device tree files end with a zero byte.
        return trim((string) @file_get_contents($this->root.$file), " \n\r\t\0");
    }
}
