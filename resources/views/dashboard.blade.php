@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1>Dashboard</h1>
        <span class="dim small num">{{ $lastUpdate->format('d.m.Y - H:i') }}</span>
    </div>

    @if ($volumes->isEmpty() && $disks->isEmpty())
        <div class="card card-head flex-wrap">
            <p>No storage data yet</p>
            <form method="POST" action="{{ route('storage.refresh') }}">
                @csrf
                <button type="submit" class="btn">Check now</button>
            </form>
        </div>
    @endif

    <div class="flow">
        @include('partials.shares-overview')
        @include('partials.disks-overview')

        @foreach ($cameras as $camera)
            <div class="card">
                <div class="card-head">
                    <h3>{{ $camera->name }}</h3>
                    <span class="dim mono">{{ $camera->ip_address }}</span>
                </div>
                <div class="shot">
                    <img src="{{ route('cameras.feed', $camera) }}" alt="{{ $camera->name }}" loading="lazy" class="w-full h-full object-contain">
                </div>
            </div>
        @endforeach

        @foreach ($sensors as $sensor)
            @include('partials.sensor-card')
        @endforeach
    </div>

    {{-- Sensors and cameras are refreshed every minute. --}}
    <script>setTimeout(() => location.reload(), 60000)</script>
@endsection
