<?php

namespace App\Nas;

/**
 * A physical drive that is connected right now. See App\Services\StorageInspector.
 */
class Disk
{
    /**
     * Overall state for display: failing, warning, ok or unknown.
     */
    public string $status {
        get => match (true) {
            $this->health_passed === false => 'failing',
            ($this->bad_sectors ?? 0) > 0, $this->test_failed => 'warning',
            $this->health_passed === true => 'ok',
            default => 'unknown',
        };
    }

    public bool $test_failed {
        get => ($this->smart['self_test']['passed'] ?? null) === false;
    }

    public bool $can_test {
        get => $this->smart['can_test'] ?? false;
    }

    /**
     * How many percent of a self-test are done, null when none is going on.
     */
    public ?int $testing {
        get => $this->smart['testing'] ?? null;
    }

    /**
     * The status in words, and the CSS class for its colour.
     */
    public string $health {
        get => ['ok' => 'Healthy', 'warning' => 'Warning', 'failing' => 'Failing', 'unknown' => 'No SMART'][$this->status];
    }

    public string $tone {
        get => ['ok' => 'tone-ok', 'warning' => 'tone-warn', 'failing' => 'tone-bad', 'unknown' => 'dim'][$this->status];
    }

    public string $name {
        get => $this->model ? basename($this->path)." · {$this->model}" : basename($this->path);
    }

    /**
     * What the drive is used for, in words: "/data (RAID 5)", "Spare for /data".
     * The keys are the mount points.
     *
     * @var array<string, string>
     */
    public array $uses {
        get {
            $uses = [];
            $spare = false;

            foreach ($this->partitions as $partition) {
                // What is inside a partition follows it, one level deeper.
                $spare = $partition['spare'] || ($spare && $partition['depth'] > 0);
                $raid = preg_match('/^raid(\d+)$/', $partition['type'], $match) ? " (RAID {$match[1]})" : '';

                foreach ($partition['mounts'] as $mount) {
                    $name = ['/' => 'System', '[SWAP]' => 'Swap'][$mount] ?? $mount;
                    $uses[$mount] = $spare ? "Spare for {$name}" : $name.$raid;
                }

                if ($partition['encryption'] === 'locked') {
                    $uses[$partition['name']] = 'Encrypted, locked';
                }
            }

            return $uses;
        }
    }

    /**
     * Sizes are floats because PHP integers end at 2 GB on 32-bit machines.
     *
     * @param  array<int, array<string, mixed>>  $partitions
     * @param  array<string, mixed>|null  $smart
     */
    public function __construct(
        public readonly string $path,
        public readonly ?string $model,
        public readonly ?string $serial,
        public readonly float $size_bytes,
        public readonly ?string $transport,
        public readonly bool $rotational,
        public readonly array $partitions,
        public readonly bool $smart_available,
        public readonly ?bool $health_passed,
        public readonly ?float $temperature,
        public readonly ?int $power_on_hours,
        public readonly ?int $bad_sectors,
        public readonly ?array $smart,
    ) {
    }
}
