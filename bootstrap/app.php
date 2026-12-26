<?php

use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\SecurityHeaders;
use App\Jobs\CaptureCameras;
use App\Jobs\ReadSensors;
use App\Services\ActionLog;
use App\Services\Connections;
use App\Services\SelfTests;
use App\Services\Trash;
use App\Services\Updates;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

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

        $schedule->call(fn () => app(Connections::class)->look())->name('connections')->everyMinute()->withoutOverlapping();
        $schedule->call(fn () => app(SelfTests::class)->startDue())->name('smart-tests')->everyMinute()->withoutOverlapping();

        // Once a day, but not at a fixed time: the timer may run less often than every minute.
        $schedule->call(function () {
            if (($days = config('kellari.trash_days')) > 0 && Cache::add('trash-checked', true, now()->addDay())) {
                [$deleted, $failed] = app(Trash::class)->empty($days);

                if ($deleted || $failed) {
                    ActionLog::record("Deleted {$deleted} from the trash after {$days} days".($failed ? ", {$failed} could not be" : ''), failed: $failed > 0);
                }
            }
        })->name('trash')->everyMinute()->withoutOverlapping();
    })
    ->create();
