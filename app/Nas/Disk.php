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
            ($this->bad_sectors ?? 0) > 0 => 'warning',
            $this->health_passed === true => 'ok',
            default => 'unknown',
        };
    }

    public string $name {
        get => $this->model ? basename($this->path)." · {$this->model}" : basename($this->path);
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
