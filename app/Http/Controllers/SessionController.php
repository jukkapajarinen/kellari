<?php

namespace App\Http\Controllers;

use App\Services\ActionLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SessionController
{
    private const TRIES_PER_NAME = 5;

    private const TRIES_PER_ADDRESS = 20;

    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ]);

        // For each name, and for everything from one address, so trying one
        // password on many names doesn't help either.
        $byName = 'login|'.Str::transliterate(Str::lower($request->string('username'))).'|'.$request->ip();
        $byAddress = 'login|'.$request->ip();

        // Counted before the password is checked, which takes seconds, and one
        // request after the other, so many tries at the same time don't slip through.
        $seconds = Cache::lock('login-count', 10)->block(10, function () use ($byName, $byAddress) {
            foreach ([$byName => self::TRIES_PER_NAME, $byAddress => self::TRIES_PER_ADDRESS] as $key => $tries) {
                if (RateLimiter::tooManyAttempts($key, $tries)) {
                    return max(1, RateLimiter::availableIn($key));
                }
            }

            RateLimiter::hit($byName, 60);
            RateLimiter::hit($byAddress, 600);

            return null;
        });

        if ($seconds !== null) {
            throw ValidationException::withMessages([
                'username' => trans('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)]),
            ]);
        }

        if (! Auth::attempt($request->only('username', 'password'))) {
            // Names that don't exist are left out: people type passwords in the wrong field.
            $name = $request->input('username');
            $blocked = match (true) {
                RateLimiter::tooManyAttempts($byAddress, self::TRIES_PER_ADDRESS) => ', address blocked for up to 10 minutes after '.self::TRIES_PER_ADDRESS.' tries',
                RateLimiter::tooManyAttempts($byName, self::TRIES_PER_NAME) => ', blocked for a minute after '.self::TRIES_PER_NAME.' tries',
                default => '',
            };
            ActionLog::record("Login failed{$blocked}", posix_getpwnam($name) ? $name : 'Unknown user', failed: true);

            throw ValidationException::withMessages([
                'username' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($byName);
        RateLimiter::decrement($byAddress, 600);

        $request->session()->regenerate();

        ActionLog::record('Logged in');

        return redirect()->intended('/dashboard');
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        ActionLog::record('Logged out');

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
