<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sensor extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'mac',
        'reachable',
        'order',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'reachable' => 'boolean',
    ];

    public function data() {
        return $this->hasMany(SensorData::class);
    }

    public function latestData() {
        return $this->hasOne(SensorData::class)->latestOfMany();
    }

    /**
     * Whether there have been no readings lately.
     */
    public function getFailingAttribute(): bool
    {
        return ! $this->latestData?->created_at->gte(now()->subMinutes(config('kellari.failing_after')));
    }
}
