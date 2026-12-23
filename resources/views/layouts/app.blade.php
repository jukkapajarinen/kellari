<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('layouts.partials.head')
    </head>
    <body class="app antialiased flex flex-col">
        <nav class="topbar">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-6">
                <a href="{{ route('dashboard') }}" class="brand"><img src="{{ asset('favicon.svg') }}?v={{ filemtime(public_path('favicon.svg')) }}" alt=""><span>{{ config('app.name') }}</span></a>

                <div class="hidden lg:flex flex-1 items-center gap-1">
                    @include('layouts.partials.nav-links')
                </div>

                <div class="hidden lg:flex items-center gap-4 text-sm">
                    <span class="dim">{{ Auth::user()->name }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn ghost">{{ __('Log Out') }}</button>
                    </form>
                </div>

                <details class="relative lg:hidden">
                    <summary class="btn ghost" aria-label="{{ __('Menu') }}"><x-icon name="menu"/></summary>
                    <div class="menu card space-y-1">
                        @include('layouts.partials.nav-links')
                        <div class="flex items-center justify-between gap-3 pt-2 pl-3 text-sm">
                            <span class="dim">{{ Auth::user()->name }}</span>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="btn ghost">{{ __('Log Out') }}</button>
                            </form>
                        </div>
                    </div>
                </details>
            </div>
        </nav>

        <main class="flex-1 w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-5">
            @yield('content')
        </main>

        @include('layouts.partials.version')
    </body>
</html>
