<?php

namespace App\Http\Controllers;

use App\Models\Camera;
use App\Models\Sensor;
use App\Nas\Share;
use App\Services\Shares;
use App\Services\StorageInspector;

class DashboardController
{
    /**
     * Number of most recent readings to show per sensor.
     */
    private const HISTORY_SIZE = 30;

    public function index(Shares $allShares, StorageInspector $storage)
    {
        $disks = $storage->disks();
        $shares = $allShares->all()->each(fn (Share $share) => $share->volume = $share->findVolume($storage->volumes()));

        $sensors = collect();
        $cameras = collect();

        if (config('kellari.modules.sensors')) {
            $sensors = Sensor::with(['latestData', 'data' => function ($query) {
                $query->latest()->limit(self::HISTORY_SIZE);
            }])->orderBy('order')->get()->reject(fn ($sensor) => $sensor->data->isEmpty());

            // The eager-loaded data comes back newest-first; flip it to
            // chronological order so charts read left (old) to right (new).
            $sensors->each(fn ($sensor) => $sensor->setRelation('data', $sensor->data->reverse()->values()));
        }

        if (config('kellari.modules.cameras')) {
            $cameras = Camera::orderBy('order')->get()->reject(fn ($camera) => ! $camera->has_snapshot);
        }

        // Sensors and cameras are refreshed every minute, so the page reloads each minute and shows the current minute mark.
        $lastUpdate = now()->startOfMinute();

        return view('dashboard', compact('disks', 'shares', 'sensors', 'cameras', 'lastUpdate'));
    }
}
