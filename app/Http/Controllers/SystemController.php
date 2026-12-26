<?php

namespace App\Http\Controllers;

use App\Services\ActionLog;
use App\Services\Connections;
use App\Services\ShareStatus;
use App\Services\SystemInfo;
use App\Services\Updates;

class SystemController
{
    /**
     * Display the machine, its services and its users as they are now.
     */
    public function show(SystemInfo $system, Updates $updates, Connections $connections)
    {
        return view('system', [
            'facts' => $system->facts(),
            'usage' => $system->usage(),
            'temperature' => $system->temperature(),
            'fans' => $system->fans(),
            'arrays' => $system->arrays(),
            'services' => $system->services(),
            'users' => $system->users(),
            'connections' => $connections->all(),
            'updates' => $updates->available(),
            'checking' => $updates->checking(),
        ]);
    }

    /**
     * Look for updates again; everything else always is up to date.
     */
    public function refresh(Updates $updates, ShareStatus $shares)
    {
        $shares->refresh();
        $updates->checkInBackground();
        ActionLog::record('Checked the system again');

        return redirect()->route('system.show')->with('success', 'System checked. Looking for updates can take a few minutes.');
    }
}
