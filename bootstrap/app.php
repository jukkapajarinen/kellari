<?php

use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\SecurityHeaders;
use App\Jobs\CaptureCameras;
use App\Jobs\ReadSensors;
use App\Services\Updates;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->redirectGuestsTo(fn (Request $request) => $request->expectsJson() ? null : route('login'));
        $middleware->redirectUsersTo('/dashboard');
        $middleware->append(SecurityHeaders::class);
        $middleware->alias(['module' => EnsureModuleEnabled::class]);

        $middleware->trimStrings(except: [
            'password',
            // File names may start or end with a space.
            'file',
            'folder',
        ]);
    })
    ->withExceptions()
    ->withSchedule(function (Schedule $schedule) {
        $schedule->job(new CaptureCameras())->everyMinute()->withoutOverlapping()->when(fn () => config('kellari.modules.cameras'));
        $schedule->job(new ReadSensors())->everyMinute()->withoutOverlapping()->when(fn () => config('kellari.modules.sensors'));
        $schedule->call(fn () => app(Updates::class)->check())->name('updates')->everyMinute()->withoutOverlapping()->when(fn () => app(Updates::class)->outdated());
    })
    ->create();
