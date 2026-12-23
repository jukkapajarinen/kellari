<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A physical drive as last seen by the storage check. Rows are keyed by serial
 * number (or device path when the drive reports none), so a drive keeps its
 * history when it moves to another port, and a drive that stops
 * showing up is kept with present = false rather than deleted.
 */
class Disk extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'identifier',
        'name',
        'path',
        'model',
        'serial',
        'size_bytes',
        'transport',
        'rotational',
        'present',
        'smart_available',
        'health_passed',
        'temperature',
        'power_on_hours',
        'bad_sectors',
        'partitions',
        'smart',
        'checked_at',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'size_bytes' => 'integer',
        'rotational' => 'boolean',
        'present' => 'boolean',
        'smart_available' => 'boolean',
        'health_passed' => 'boolean',
        'temperature' => 'float',
        'power_on_hours' => 'integer',
        'bad_sectors' => 'integer',
        'partitions' => 'array',
        'smart' => 'array',
        'checked_at' => 'datetime',
    ];

    /**
     * Overall state for display: missing, failing, warning, ok or unknown.
     */
    public function getStatusAttribute(): string
    {
        return match (true) {
            ! $this->present => 'missing',
            $this->health_passed === false => 'failing',
            ($this->bad_sectors ?? 0) > 0 => 'warning',
            $this->health_passed === true => 'ok',
            default => 'unknown',
        };
    }
}
