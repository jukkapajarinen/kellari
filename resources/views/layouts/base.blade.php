<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#0a1a30">

        <title>@yield('title') · {{ config('app.name') }}</title>

        @php $asset = fn (string $path) => asset($path).'?v='.filemtime(public_path($path)); @endphp
        <link rel="icon" href="{{ $asset('favicon.ico') }}" sizes="32x32">
        <link rel="icon" href="{{ $asset('favicon.svg') }}" type="image/svg+xml">
        <link rel="apple-touch-icon" href="{{ $asset('apple-touch-icon.png') }}">
        <link rel="stylesheet" href="{{ asset('lib/tailwindcss/tailwind.min.css') }}">
        <link rel="stylesheet" href="{{ $asset('css/kellari.css') }}">
    </head>
    @yield('body')
</html>
