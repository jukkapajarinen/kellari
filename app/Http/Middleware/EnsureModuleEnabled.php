<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 for the pages of an optional module (sensors, cameras) that is
 * switched off in config/kellari.php.
 */
class EnsureModuleEnabled
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        abort_unless(config("kellari.modules.{$module}"), 404);

        return $next($request);
    }
}
