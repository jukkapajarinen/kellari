<?php

namespace App\Providers;

use App\Auth\LinuxUserProvider;
use App\Models\Camera;
use App\Models\Sensor;
use App\Nas\Volume;
use App\Services\Shares;
use App\Services\ShareStatus;
use App\Services\StorageInspector;
use App\Services\SystemInfo;
use App\Services\SystemShares;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Shared, so that one page asks the system only once.
        $this->app->scoped(Shares::class);
        $this->app->scoped(SystemShares::class);
        $this->app->scoped(ShareStatus::class);
        $this->app->scoped(StorageInspector::class);
    }

    public function boot(): void
    {
        Auth::provider('linux', fn () => new LinuxUserProvider());

        View::composer('layouts.app', function ($view) {
            $shares = app(Shares::class)->all();
            $view->with('shareCount', $shares->count());
            $view->with('shareProblemCount', $shares->whereNotNull('problem')->count());
            $storage = app(StorageInspector::class);
            $view->with('storageProblemCount', $storage->disks()->whereIn('status', ['failing', 'warning'])->count()
                + $storage->volumes()->filter(fn (Volume $volume) => ! $volume->present || $volume->nearly_full)->count()
                + collect(app(SystemInfo::class)->arrays())->where('tone', 'bad')->count());

            $sensors = config('kellari.modules.sensors') ? Sensor::with('latestData')->get() : collect();
            $view->with('sensorCount', $sensors->count());
            $view->with('sensorProblemCount', $sensors->where('failing', true)->count());

            // Without the snapshots, which are large.
            $cameras = config('kellari.modules.cameras') ? Camera::get(['id', 'snapshot_captured_at']) : collect();
            $view->with('cameraCount', $cameras->count());
            $view->with('cameraProblemCount', $cameras->where('failing', true)->count());
        });
    }
}
