<?php

namespace App\Services;

use App\Models\Disk;
use App\Models\Volume;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

/**
 * Reads the machine's drives (lsblk + smartctl) and mounted filesystems
 * (findmnt) and mirrors them into the disks and volumes tables, so pages read
 * the database instead of shelling out on every request.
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
     * Run a full check: refresh every disk and volume.
     */
    public function refresh(): void
    {
        $now = now();

        $this->refreshDisks($now);
        $this->refreshVolumes($now);
    }

    private function refreshDisks($now): void
    {
        $result = Process::run(['lsblk', '--json', '--bytes', '-o', 'NAME,PATH,TYPE,SIZE,MODEL,SERIAL,TRAN,ROTA,FSTYPE,LABEL,PARTLABEL,MOUNTPOINTS']);

        if (! $result->successful()) {
            Log::error('Storage check: lsblk failed: '.trim($result->errorOutput()));

            // Without a device list there's no telling which drives are gone,
            // so leave the stored state alone rather than mark all missing.
            return;
        }

        $devices = collect(json_decode($result->output(), true)['blockdevices'] ?? [])
            ->filter(fn (array $device) => ($device['type'] ?? null) === 'disk'
                && ! preg_match(self::IGNORED_DEVICES, $device['name'] ?? ''));

        $seen = [];

        foreach ($devices as $device) {
            $serial = trim((string) ($device['serial'] ?? '')) ?: null;
            $model = trim((string) ($device['model'] ?? '')) ?: null;
            $identifier = $serial ? "serial:{$serial}" : "path:{$device['path']}";

            $disk = Disk::firstOrNew(['identifier' => $identifier]);
            $disk->fill([
                'name' => $model ? "{$device['name']} · {$model}" : $device['name'],
                'path' => $device['path'],
                'model' => $model,
                'serial' => $serial,
                'size_bytes' => (int) ($device['size'] ?? 0),
                'transport' => $device['tran'] ?? null,
                'rotational' => (bool) ($device['rota'] ?? false),
                'partitions' => $this->partitions($device),
                'present' => true,
                'checked_at' => $now,
            ] + $this->readSmart($device['path']));
            $disk->save();

            $seen[] = $disk->id;
        }

        Disk::whereNotIn('id', $seen)->update(['present' => false]);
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
                'size_bytes' => (int) ($device['size'] ?? 0),
                'fstype' => $device['fstype'] ?? null,
                'label' => ($device['label'] ?? null) ?: ($device['partlabel'] ?? null),
                'mounts' => array_values(array_filter($device['mountpoints'] ?? [])),
                'encryption' => $encrypted ? ($unlocked ? 'unlocked' : 'locked') : null,
            ];
        }

        foreach ($children as $child) {
            array_push($rows, ...$this->partitions($child, $depth));
        }

        return $rows;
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
            Log::info("Storage check: no SMART data for {$path}: ".trim($result->errorOutput() ?: ($data['smartctl']['messages'][0]['string'] ?? 'unsupported')));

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

    private function refreshVolumes($now): void
    {
        $result = Process::run([
            'findmnt', '--json', '--list', '--bytes',
            '-t', implode(',', config('kellari.filesystem_types')),
            '-o', 'SOURCE,TARGET,FSTYPE,SIZE,USED,AVAIL',
        ]);

        // findmnt exits 1 when nothing matches, which is a valid (empty) answer.
        if (! $result->successful() && trim($result->output()) !== '') {
            Log::error('Storage check: findmnt failed: '.trim($result->errorOutput()));

            return;
        }

        $seen = [];

        foreach (json_decode($result->output() ?: '{}', true)['filesystems'] ?? [] as $filesystem) {
            $volume = Volume::updateOrCreate(['mount_point' => $filesystem['target']], [
                'source' => $filesystem['source'],
                'fstype' => $filesystem['fstype'],
                'size_bytes' => (int) ($filesystem['size'] ?? 0),
                'used_bytes' => (int) ($filesystem['used'] ?? 0),
                'available_bytes' => (int) ($filesystem['avail'] ?? 0),
                'present' => true,
                'checked_at' => $now,
            ]);

            $seen[] = $volume->id;
        }

        Volume::whereNotIn('id', $seen)->update(['present' => false]);
    }
}
