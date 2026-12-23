<?php

namespace App\Providers;

use App\Auth\LinuxUserProvider;
use App\Models\Camera;
use App\Models\Sensor;
use App\Services\Shares;
use App\Services\StorageInspector;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Shared, so that one page asks the system only once.
        $this->app->scoped(Shares::class);
        $this->app->scoped(StorageInspector::class);
    }

    public function boot(): void
    {
        Auth::provider('linux', fn () => new LinuxUserProvider());

        View::composer('layouts.app', function ($view) {
            $view->with('shareCount', app(Shares::class)->all()->count());
            $storage = app(StorageInspector::class);
            $view->with('storageProblemCount', $storage->disks()->whereIn('status', ['failing', 'warning'])->count()
                + $storage->volumes()->where('present', false)->count());
            $view->with('sensorCount', config('kellari.modules.sensors') ? Sensor::count() : 0);
            $view->with('cameraCount', config('kellari.modules.cameras') ? Camera::count() : 0);
        });
    }
}
