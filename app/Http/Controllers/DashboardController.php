<?php

namespace App\Http\Controllers;

use App\Models\Camera;
use App\Models\Disk;
use App\Models\Sensor;
use App\Models\Share;
use App\Models\Volume;

class DashboardController
{
    /**
     * Number of most recent readings to show per sensor.
     */
    private const HISTORY_SIZE = 30;

    public function index()
    {
        $volumes = Volume::all();
        $disks = Disk::orderBy('path')->get();
        $shares = Share::orderBy('name')->get()
            ->each(fn (Share $share) => $share->setRelation('volume', $share->findVolume($volumes)));

        $sensors = collect();
        $cameras = collect();

        if (config('kellari.modules.sensors')) {
            $sensors = Sensor::with(['data' => function ($query) {
                $query->latest()->limit(self::HISTORY_SIZE);
            }])->orderBy('order')->get()->reject(fn ($sensor) => $sensor->data->isEmpty());

            // The eager-loaded data comes back newest-first; flip it to
            // chronological order so charts read left (old) to right (new).
            $sensors->each(fn ($sensor) => $sensor->setRelation('data', $sensor->data->reverse()->values()));
        }

        if (config('kellari.modules.cameras')) {
            $cameras = Camera::orderBy('order')->get()->reject(fn ($camera) => ! $camera->has_snapshot);
        }

        // Sensors and cameras are refreshed every minute, storage every five,
        // so the page reloads each minute and shows the current minute mark.
        $lastUpdate = now()->startOfMinute();

        return view('dashboard', compact('volumes', 'disks', 'shares', 'sensors', 'cameras', 'lastUpdate'));
    }
}
