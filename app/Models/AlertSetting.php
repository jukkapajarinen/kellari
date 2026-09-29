<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class AlertSetting extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'type',
        'enabled',
        'threshold',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'enabled' => 'boolean',
        'threshold' => 'float',
    ];

    /**
     * Settings for every alert type keyed by type, falling back to the
     * defaults in Alert::TYPES for any type that has no row yet.
     *
     * @return Collection<string, AlertSetting>
     */
    public static function allByType(): Collection
    {
        $stored = static::all()->keyBy('type');

        return collect(Alert::TYPES)->map(fn (array $definition, string $type) => $stored->get($type)
            ?? new static(['type' => $type, 'enabled' => true, 'threshold' => $definition['threshold']]));
    }
}
