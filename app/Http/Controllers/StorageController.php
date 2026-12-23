<?php

namespace App\Http\Controllers;

use App\Jobs\CheckStorage;
use App\Models\Disk;
use App\Models\Volume;

class StorageController
{
    /**
     * Display drives and mounted filesystems as of the last storage check.
     */
    public function list()
    {
        return view('storage', [
            'disks' => Disk::orderByDesc('present')->orderBy('path')->get(),
            'volumes' => Volume::orderByDesc('present')->orderBy('mount_point')->get(),
            'lastCheck' => Disk::max('checked_at') ?? Volume::max('checked_at'),
        ]);
    }

    /**
     * Run a storage check now instead of waiting for the scheduler.
     */
    public function refresh()
    {
        CheckStorage::dispatchSync();

        return redirect()->route('storage.list')->with('success', 'Storage checked.');
    }

    /**
     * Forget a drive that has been removed for good. Only drives that are no
     * longer detected can be forgotten; a present one would just reappear.
     */
    public function forget(Disk $disk)
    {
        abort_if($disk->present, 422, 'Only missing disks can be forgotten.');

        $disk->delete();

        return redirect()->route('storage.list')->with('success', "Forgot {$disk->name}.");
    }
}
