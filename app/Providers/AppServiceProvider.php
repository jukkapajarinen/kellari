<?php

namespace App\Providers;

use App\Auth\LinuxUserProvider;
use App\Models\Camera;
use App\Models\Disk;
use App\Models\Sensor;
use App\Models\Share;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Auth::provider('linux', fn () => new LinuxUserProvider());

        View::composer('layouts.app', function ($view) {
            $view->with('shareCount', Share::count());
            $view->with('storageProblemCount', Disk::all()->whereIn('status', ['missing', 'failing', 'warning'])->count());
            $view->with('sensorCount', config('kellari.modules.sensors') ? Sensor::count() : 0);
            $view->with('cameraCount', config('kellari.modules.cameras') ? Camera::count() : 0);
        });
    }
}
