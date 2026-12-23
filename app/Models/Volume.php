<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A mounted filesystem as last seen by the storage check.
 */
class Volume extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'mount_point',
        'source',
        'fstype',
        'size_bytes',
        'used_bytes',
        'available_bytes',
        'present',
        'checked_at',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'size_bytes' => 'integer',
        'used_bytes' => 'integer',
        'available_bytes' => 'integer',
        'present' => 'boolean',
        'checked_at' => 'datetime',
    ];

    /**
     * Used space as a percentage of what the filesystem can hand out. Reserved
     * blocks (ext4 keeps 5% for root) are left out, the same way df counts it,
     * so a full disk reads 100% rather than 95%.
     */
    public function getUsedPercentAttribute(): float
    {
        $usable = $this->used_bytes + $this->available_bytes;

        return $usable > 0 ? round($this->used_bytes / $usable * 100, 1) : 0.0;
    }
}
