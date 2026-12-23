<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('layouts.partials.head')
    </head>
    <body class="app antialiased">
        <main class="min-h-screen flex flex-col items-center justify-center gap-6 p-4">
            <div class="brand" style="font-size:2rem"><img src="{{ asset('favicon.svg') }}?v={{ filemtime(public_path('favicon.svg')) }}" alt="" style="width:3.5rem;height:3.5rem"><span>{{ config('app.name') }}</span></div>
            <div class="card w-full max-w-sm p-6 sm:p-8">
                @yield('content')
            </div>
            @include('layouts.partials.version')
        </main>
    </body>
</html>
