<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Alert extends Model
{
    use HasFactory;

    public const CAMERA_MOTION = 'camera_motion';
    public const CAMERA_UNREACHABLE = 'camera_unreachable';
    public const BATTERY_LOW = 'battery_low';
    public const HUMIDITY_LOW = 'humidity_low';
    public const HUMIDITY_HIGH = 'humidity_high';
    public const TEMPERATURE_LOW = 'temperature_low';
    public const TEMPERATURE_HIGH = 'temperature_high';

    /**
     * Every alert type, with its default threshold and how that threshold is
     * presented on the settings form.
     *
     * @var array<string, array{label: string, threshold: float, threshold_label: string, unit: string, min: float, max: float, step: string}>
     */
    public const TYPES = [
        self::CAMERA_MOTION => [
            'label' => 'Movement detected',
            'threshold' => 5,
            'threshold_label' => 'Changed pixels at least',
            'unit' => '%',
            'min' => 0.1, 'max' => 100, 'step' => '0.1',
        ],
        self::CAMERA_UNREACHABLE => [
            'label' => 'Camera not reachable',
            'threshold' => 3,
            'threshold_label' => 'Failed attempts in a row',
            'unit' => 'attempts',
            'min' => 1, 'max' => 100, 'step' => '1',
        ],
        self::BATTERY_LOW => [
            'label' => 'Battery low',
            'threshold' => 10,
            'threshold_label' => 'Battery below',
            'unit' => '%',
            'min' => 0, 'max' => 100, 'step' => '1',
        ],
        self::HUMIDITY_LOW => [
            'label' => 'Humidity low',
            'threshold' => 10,
            'threshold_label' => 'Humidity under',
            'unit' => '%',
            'min' => 0, 'max' => 100, 'step' => '0.1',
        ],
        self::HUMIDITY_HIGH => [
            'label' => 'Humidity high',
            'threshold' => 80,
            'threshold_label' => 'Humidity over',
            'unit' => '%',
            'min' => 0, 'max' => 100, 'step' => '0.1',
        ],
        self::TEMPERATURE_LOW => [
            'label' => 'Temperature low',
            'threshold' => 0,
            'threshold_label' => 'Temperature under',
            'unit' => '°C',
            'min' => -60, 'max' => 100, 'step' => '0.1',
        ],
        self::TEMPERATURE_HIGH => [
            'label' => 'Temperature high',
            'threshold' => 35,
            'threshold_label' => 'Temperature over',
            'unit' => '°C',
            'min' => -60, 'max' => 100, 'step' => '0.1',
        ],
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'type',
        'source_type',
        'source_id',
        'source_name',
        'message',
        'value',
        'seen_at',
        'resolved_at',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'value' => 'float',
        'seen_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function source()
    {
        return $this->morphTo();
    }

    public function scopeUnseen(Builder $query): Builder
    {
        return $query->whereNull('seen_at');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('resolved_at');
    }

    /**
     * Human-readable name of this alert's type.
     */
    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type]['label'] ?? $this->type;
    }
}
