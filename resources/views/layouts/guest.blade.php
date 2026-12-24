@extends('layouts.base')

@use('App\Support\Version')

@section('body')
    <body class="app antialiased">
        <main class="min-h-screen flex flex-col items-center justify-center gap-6 p-4">
            <div class="brand"><img src="{{ asset('favicon.svg') }}?v={{ filemtime(public_path('favicon.svg')) }}" alt=""><span>{{ config('app.name') }}</span></div>
            <div class="card w-full max-w-sm p-6 sm:p-8">
                @yield('content')
            </div>
            <footer class="dim small num text-center pb-6">{{ Version::label() }}</footer>
        </main>
    </body>
@endsection
