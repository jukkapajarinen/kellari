<?php

namespace App\Services;

use App\Nas\Disk;
use App\Nas\Volume;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

/**
 * Reads the machine's drives (lsblk + smartctl) and mounted filesystems
 * (findmnt). Nothing is stored, except SMART data for a few minutes.
 */
class StorageInspector
{
    /**
     * Device names that lsblk reports as type "disk" but which are not drives.
     */
    private const IGNORED_DEVICES = '/^(zram|ram|loop|nbd)\d/';

    /**
     * lsblk filesystem types that are encrypted containers.
     */
    private const ENCRYPTED_TYPES = ['crypto_LUKS', 'BitLocker'];

    /**
     * ATA attributes that count damaged or unreadable sectors: reallocated,
     * reported uncorrectable, pending and offline uncorrectable.
     */
    private const SECTOR_ATTRIBUTES = [5, 187, 197, 198];

    /**
     * NVMe drives count data in units of 1000 blocks of 512 bytes.
     */
    private const NVME_DATA_UNIT = 512000;

    /**
     * Reading SMART data is slow, so it is kept for this many seconds.
     */
    private const SMART_LIFETIME = 300;

    /**
     * Shorter while a drive tests itself, to show how far it is.
     */
    private const SMART_LIFETIME_TESTING = 30;

    /**
     * @var Collection<int, Disk>|null
     */
    private ?Collection $disks = null;

    /**
     * @var Collection<int, Volume>|null
     */
    private ?Collection $volumes = null;

    /**
     * @var array<int, string>|null
     */
    private ?array $spares = null;

    /**
     * The drives connected right now.
     *
     * @return Collection<int, Disk>
     */
    public function disks(): Collection
    {
        return $this->disks ??= $this->readDisks();
    }

    /**
     * The mounted filesystems, and after them those in /etc/fstab that should be mounted.
     *
     * @return Collection<int, Volume>
     */
    public function volumes(): Collection
    {
        return $this->volumes ??= $this->readVolumes();
    }

    /**
     * Read the SMART data again instead of waiting until it is too old.
     */
    public function refresh(): void
    {
        foreach ($this->disks() as $disk) {
            $this->forget($disk);
        }

        $this->disks = $this->volumes = $this->spares = null;
        $this->disks();
    }

    /**
     * Read the SMART data of one drive again next time.
     */
    public function forget(Disk $disk): void
    {
        Cache::forget($this->smartKey($disk->path, $disk->serial));
    }

    private function readDisks(): Collection
    {
        $columns = 'NAME,PATH,TYPE,SIZE,MODEL,SERIAL,TRAN,ROTA,FSTYPE,LABEL,PARTLABEL,MOUNTPOINT';
        $result = Process::run(['lsblk', '--json', '--bytes', '-o', $columns.'S']);

        // lsblk before 2.37 (Debian 11) only knows the column with one mount point.
        if (! $result->successful()) {
            $result = Process::run(['lsblk', '--json', '--bytes', '-o', $columns]);
        }

        if (! $result->successful()) {
            Log::error('Storage: lsblk failed: '.trim($result->errorOutput()));

            return collect();
        }

        return collect(json_decode($result->output(), true)['blockdevices'] ?? [])
            ->filter(fn (array $device) => ($device['type'] ?? null) === 'disk'
                && ! preg_match(self::IGNORED_DEVICES, $device['name'] ?? ''))
            ->map(function (array $device) {
                $serial = trim((string) ($device['serial'] ?? '')) ?: null;

                return new Disk(...[
                    'path' => $device['path'],
                    'model' => trim((string) ($device['model'] ?? '')) ?: null,
                    'serial' => $serial,
                    'size_bytes' => (float) ($device['size'] ?? 0),
                    'transport' => $device['tran'] ?? null,
                    'rotational' => (bool) ($device['rota'] ?? false),
                    'partitions' => $this->partitions($device),
                ], ...$this->smart($device['path'], $serial));
            })
            ->sortBy('path')
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function smart(string $path, ?string $serial): array
    {
        $key = $this->smartKey($path, $serial);

        if (($smart = Cache::get($key)) === null) {
            $smart = $this->readSmart($path);
            Cache::put($key, $smart, isset($smart['smart']['testing']) ? self::SMART_LIFETIME_TESTING : self::SMART_LIFETIME);
        }

        return $smart;
    }

    private function smartKey(string $path, ?string $serial): string
    {
        return 'smart:'.md5("{$path}:{$serial}");
    }

    /**
     * Flatten what lsblk found on a drive into rows in display order: its
     * partitions, and nested below them unlocked encryption, LVM and RAID. The
     * drive itself is only a row when it is used without a partition table.
     *
     * @return array<int, array<string, mixed>>
     */
    private function partitions(array $device, int $depth = 0): array
    {
        $children = $device['children'] ?? [];
        $rows = [];

        if (($device['type'] ?? null) !== 'disk' || ($device['fstype'] ?? null)) {
            // An unlocked LUKS container has a "crypt" device on top of it.
            $unlocked = in_array('crypt', array_column($children, 'type'), true);
            $encrypted = $unlocked || in_array($device['fstype'] ?? null, self::ENCRYPTED_TYPES, true);

            $rows[] = [
                'depth' => $depth++,
                'name' => $device['name'],
                'type' => $device['type'] ?? 'part',
                'size_bytes' => (float) ($device['size'] ?? 0),
                'fstype' => $device['fstype'] ?? null,
                'spare' => in_array($device['name'], $this->spares(), true),
                'label' => ($device['label'] ?? null) ?: ($device['partlabel'] ?? null),
                'mounts' => array_values(array_filter($device['mountpoints'] ?? [$device['mountpoint'] ?? null])),
                'encryption' => $encrypted ? ($unlocked ? 'unlocked' : 'locked') : null,
            ];
        }

        foreach ($children as $child) {
            array_push($rows, ...$this->partitions($child, $depth));
        }

        return $rows;
    }

    /**
     * Partitions that wait in a RAID until one of its drives fails, which
     * lsblk doesn't tell apart from those in use.
     *
     * @return array<int, string>
     */
    private function spares(): array
    {
        return $this->spares ??= preg_match_all('/(\S+)\[\d+\]\(S\)/', File::exists('/proc/mdstat') ? File::get('/proc/mdstat') : '', $matches)
            ? $matches[1]
            : [];
    }

    /**
     * Read SMART health for one drive. smartctl's exit code is a bit mask in
     * which most bits describe the drive rather than a failure to run, so the
     * JSON is parsed whenever there is some.
     *
     * @return array<string, mixed>
     */
    private function readSmart(string $path): array
    {
        $unavailable = [
            'smart_available' => false,
            'health_passed' => null,
            'temperature' => null,
            'power_on_hours' => null,
            'bad_sectors' => null,
            'smart' => null,
        ];

        $result = Process::timeout(30)->run([...config('kellari.smartctl'), '--json=c', '--all', $path]);
        $data = json_decode($result->output(), true);

        if (! is_array($data) || ! ($data['smart_support']['available'] ?? isset($data['smart_status']))) {
            Log::info("Storage: no SMART data for {$path}: ".trim($result->errorOutput() ?: ($data['smartctl']['messages'][0]['string'] ?? 'unsupported')));

            return $unavailable;
        }

        return [
            'smart_available' => true,
            'health_passed' => $data['smart_status']['passed'] ?? null,
            'temperature' => $data['temperature']['current'] ?? null,
            'power_on_hours' => $data['power_on_time']['hours'] ?? null,
            'bad_sectors' => $this->badSectors($data),
            'smart' => $this->smartDetails($data),
        ];
    }

    /**
     * The rest of what the drive reports, for the details on the storage page.
     * Values the drive doesn't report are null.
     *
     * @return array<string, mixed>
     */
    private function smartDetails(array $data): array
    {
        $nvme = $data['nvme_smart_health_information_log'] ?? [];
        $bytes = fn (string $key) => isset($nvme[$key]) ? $nvme[$key] * self::NVME_DATA_UNIT : null;

        return [
            'firmware' => $data['firmware_version'] ?? null,
            'power_cycles' => $data['power_cycle_count'] ?? $nvme['power_cycles'] ?? null,
            'error_count' => $data['ata_smart_error_log']['summary']['count'] ?? $nvme['num_err_log_entries'] ?? null,
            'wear_percent' => $nvme['percentage_used'] ?? null,
            'spare_percent' => $nvme['available_spare'] ?? null,
            'spare_threshold' => $nvme['available_spare_threshold'] ?? null,
            'written_bytes' => $bytes('data_units_written'),
            'read_bytes' => $bytes('data_units_read'),
            'unsafe_shutdowns' => $nvme['unsafe_shutdowns'] ?? null,
            'self_test' => $this->lastSelfTest($data),
            'can_test' => (bool) ($data['ata_smart_data']['capabilities']['self_tests_supported'] ?? isset($data['nvme_self_test_log'])),
            'testing' => $this->testing($data),
            'test_minutes' => $data['ata_smart_data']['self_test']['polling_minutes']['extended'] ?? null,
            'attributes' => array_map(fn (array $attribute) => [
                'id' => $attribute['id'],
                'name' => $attribute['name'],
                'value' => $attribute['value'] ?? null,
                'worst' => $attribute['worst'] ?? null,
                'threshold' => $attribute['thresh'] ?? null,
                'raw' => $attribute['raw']['string'] ?? (string) ($attribute['raw']['value'] ?? ''),
                'status' => $this->attributeStatus($attribute),
            ], $data['ata_smart_attributes']['table'] ?? []),
        ];
    }

    private function attributeStatus(array $attribute): string
    {
        return match (true) {
            ($attribute['when_failed'] ?? '') === 'now' => 'failing',
            in_array($attribute['id'], self::SECTOR_ATTRIBUTES, true) && ($attribute['raw']['value'] ?? 0) > 0 => 'warning',
            ($attribute['when_failed'] ?? '') === 'past' => 'failed_before',
            default => 'ok',
        };
    }

    /**
     * The newest entry of the drive's self-test log, which lists newest first.
     *
     * @return array<string, mixed>|null
     */
    private function lastSelfTest(array $data): ?array
    {
        if ($test = $data['ata_smart_self_test_log']['standard']['table'][0] ?? null) {
            return [
                'type' => $test['type']['string'] ?? null,
                'status' => $test['status']['string'] ?? 'Unknown',
                'passed' => $test['status']['passed'] ?? null,
                'hours' => $test['lifetime_hours'] ?? null,
            ];
        }

        if ($test = $data['nvme_self_test_log']['table'][0] ?? null) {
            $result = $test['self_test_result']['value'] ?? null;

            return [
                'type' => $test['self_test_code']['string'] ?? null,
                'status' => $test['self_test_result']['string'] ?? 'Unknown',
                // 5, 6 and 7 are failures; other values mean passed or aborted.
                'passed' => $result === null ? null : ! in_array($result, [5, 6, 7], true),
                'hours' => $test['power_on_hours'] ?? null,
            ];
        }

        return null;
    }

    /**
     * How many percent of a self-test are done, null when none is going on.
     */
    private function testing(array $data): ?int
    {
        if (isset($data['ata_smart_data']['self_test']['status']['remaining_percent'])) {
            return 100 - $data['ata_smart_data']['self_test']['status']['remaining_percent'];
        }

        return ($data['nvme_self_test_log']['current_self_test_operation']['value'] ?? 0) > 0
            ? $data['nvme_self_test_log']['current_self_test_completion_percent'] ?? 0
            : null;
    }

    /**
     * Reallocated plus pending sectors for ATA drives, media errors for NVMe.
     */
    private function badSectors(array $data): ?int
    {
        if (isset($data['nvme_smart_health_information_log']['media_errors'])) {
            return (int) $data['nvme_smart_health_information_log']['media_errors'];
        }

        $table = collect($data['ata_smart_attributes']['table'] ?? [])->keyBy('id');

        if (! $table->has(5) && ! $table->has(197)) {
            return null;
        }

        return (int) ($table[5]['raw']['value'] ?? 0) + (int) ($table[197]['raw']['value'] ?? 0);
    }

    private function readVolumes(): Collection
    {
        $types = config('kellari.filesystem_types');

        $mounted = collect($this->findmnt(['--bytes', '-t', implode(',', $types), '-o', 'SOURCE,TARGET,FSTYPE,SIZE,USED,AVAIL']))
            // Docker mounts single files like /etc/hosts, and in development the project itself.
            ->reject(fn (array $filesystem) => is_file($filesystem['target'])
                || ($filesystem['target'] === base_path() && file_exists('/.dockerenv')))
            ->map(fn (array $filesystem) => new Volume(
                mount_point: $filesystem['target'],
                source: $filesystem['source'],
                fstype: $filesystem['fstype'],
                size_bytes: (float) ($filesystem['size'] ?? 0),
                used_bytes: (float) ($filesystem['used'] ?? 0),
                available_bytes: (float) ($filesystem['avail'] ?? 0),
            ))
            // Of filesystems mounted over each other, only the last is visible.
            ->keyBy('mount_point')
            ->sortKeys();

        $missing = collect($this->findmnt(['--fstab', '-o', 'SOURCE,TARGET,FSTYPE,OPTIONS']))
            ->filter(fn (array $filesystem) => str_starts_with($filesystem['target'] ?? '', '/')
                && ! $mounted->has($filesystem['target'])
                && array_intersect(explode(',', $filesystem['fstype'] ?? ''), [...$types, 'auto'])
                // These are not mounted at startup, so being unmounted is normal.
                && ! array_intersect(explode(',', $filesystem['options'] ?? ''), ['noauto', 'x-systemd.automount']))
            ->map(fn (array $filesystem) => new Volume(
                mount_point: $filesystem['target'],
                source: $filesystem['source'],
                fstype: $filesystem['fstype'],
                present: false,
            ));

        return $mounted->values()->concat($missing->values());
    }

    /**
     * @param  array<int, string>  $arguments
     * @return array<int, array<string, mixed>>
     */
    private function findmnt(array $arguments): array
    {
        $result = Process::run(['findmnt', '--json', '--list', ...$arguments]);

        // findmnt exits 1 without a message when nothing matches.
        if (! $result->successful() && trim($result->errorOutput()) !== '') {
            Log::error('Storage: findmnt failed: '.trim($result->errorOutput()));
        }

        return json_decode($result->output(), true)['filesystems'] ?? [];
    }
}
