<?php

namespace App\Nas;

/**
 * A mounted filesystem, or one that /etc/fstab says should be mounted but
 * isn't. See App\Services\StorageInspector.
 */
class Volume
{
    /**
     * Used space as a percentage of what the filesystem can hand out. Reserved
     * blocks (ext4 keeps 5% for root) are left out, the same way df counts it,
     * so a full disk reads 100% rather than 95%.
     */
    public float $used_percent {
        get {
            $usable = $this->used_bytes + $this->available_bytes;

            return $usable > 0 ? round($this->used_bytes / $usable * 100, 1) : 0.0;
        }
    }

    /**
     * Full enough to need attention.
     */
    public bool $nearly_full {
        get => $this->used_percent >= 90;
    }

    /**
     * Sizes are floats because PHP integers end at 2 GB on 32-bit machines.
     *
     * @param  bool  $present  whether it is mounted
     */
    public function __construct(
        public readonly string $mount_point,
        public readonly string $source,
        public readonly string $fstype,
        public readonly float $size_bytes = 0,
        public readonly float $used_bytes = 0,
        public readonly float $available_bytes = 0,
        public readonly bool $present = true,
    ) {
    }
}
