<?php

namespace App\Http\Controllers;

use App\Services\ActionLog;
use App\Services\StorageInspector;

class StorageController
{
    public function __construct(private StorageInspector $storage)
    {
    }

    /**
     * Display the drives and filesystems as they are now.
     */
    public function list()
    {
        return view('storage', ['disks' => $this->storage->disks(), 'volumes' => $this->storage->volumes()]);
    }

    /**
     * Read the SMART data again; everything else always is up to date.
     */
    public function refresh()
    {
        $this->storage->refresh();
        ActionLog::record('Checked the drives again');

        return redirect()->route('storage.list')->with('success', 'Storage checked.');
    }
}
