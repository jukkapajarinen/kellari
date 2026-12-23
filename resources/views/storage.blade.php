@extends('layouts.app')

@section('title', 'Storage')

@use('App\Support\Bytes')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1>Storage</h1>
        <form method="POST" action="{{ route('storage.refresh') }}">
            @csrf
            <span class="dim small num mr-3">{{ $lastCheck ? \Illuminate\Support\Carbon::parse($lastCheck)->format('d.m.Y - H:i:s') : 'Not checked yet' }}</span>
            <button type="submit" class="btn">{{ __('Check Now') }}</button>
        </form>
    </div>

    @include('partials.flash')

    @if ($disks->where('present', true)->isNotEmpty() && $disks->where('smart_available', true)->isEmpty())
        <div class="note tone-warn">
            <x-icon name="warning"/>
            <div>
                @if (file_exists('/.dockerenv'))
                    No SMART data: the container can't see the drives. Start it with <span class="mono">docker compose -f compose.yaml -f compose.smart.yaml up -d app</span>
                @else
                    No SMART data. Check that <span class="mono">smartmontools</span> and <span class="mono">deploy/sudoers</span> are installed.
                @endif
            </div>
        </div>
    @endif

    @forelse ($disks as $disk)
        <section class="card {{ $disk->present ? '' : 'gone' }}">
            <div class="card-head flex-wrap">
                <div class="flex items-center gap-3 min-w-0">
                    <x-icon name="disk" class="tone-ok"/>
                    <h2>{{ $disk->model ?? 'Unknown model' }}</h2>
                    <span class="dim mono">{{ $disk->path }}</span>
                </div>
                <div class="flex items-center gap-4">
                    @unless ($disk->present)
                        <form method="POST" action="{{ route('storage.disks.forget', $disk) }}" onsubmit="return confirm('Forget this disk? Do this only if it was removed on purpose.');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="link danger">Forget</button>
                        </form>
                    @endunless
                    <x-disk-status :disk="$disk"/>
                </div>
            </div>
            <ul class="card-body facts num">
                <li>{{ Bytes::format($disk->size_bytes, 0) }}</li>
                <li>{{ strtoupper($disk->transport ?? '') }} {{ $disk->rotational ? 'HDD' : 'SSD' }}</li>
                @if ($disk->temperature !== null)
                    <li class="{{ $disk->temperature >= 50 ? 'tone-bad' : '' }}">{{ number_format($disk->temperature, 0) }} °C</li>
                @endif
                @if ($disk->power_on_hours !== null)
                    <li title="{{ number_format($disk->power_on_hours) }} hours">{{ number_format($disk->power_on_hours / 24 / 365, 1) }} years on</li>
                @endif
                @if ($disk->bad_sectors !== null)
                    <li class="{{ $disk->bad_sectors > 0 ? 'tone-bad' : '' }}">{{ $disk->bad_sectors }} bad sectors</li>
                @endif
            </ul>
            @include('partials.partitions')
            @include('partials.smart')
        </section>
    @empty
        <div class="card p-8 text-center dim">No disks</div>
    @endforelse

    <section class="card">
        <div class="scroll">
            <table class="tbl slim">
                <thead>
                    <tr><th>Mounted at</th><th>Device</th><th>Type</th><th class="w-1/3">Used</th><th class="r">Free</th><th class="r">Size</th></tr>
                </thead>
                <tbody>
                    @forelse ($volumes as $volume)
                        <tr class="row {{ $volume->present ? '' : 'gone' }}">
                            <td>
                                <span class="mono font-semibold">{{ $volume->mount_point }}</span>
                                @unless ($volume->present)
                                    <x-pill tone="bad">Not mounted</x-pill>
                                @endunless
                            </td>
                            <td class="dim mono">{{ $volume->source }}</td>
                            <td class="dim">{{ $volume->fstype }}</td>
                            <td>
                                <div class="flex items-center gap-3">
                                    <x-usage :percent="$volume->used_percent" :label="'Used space on '.$volume->mount_point"/>
                                    <span class="w-10 text-right num">{{ number_format($volume->used_percent, 0) }}%</span>
                                </div>
                            </td>
                            <td class="r num whitespace-nowrap">{{ Bytes::format($volume->available_bytes) }}</td>
                            <td class="r num dim whitespace-nowrap">{{ Bytes::format($volume->size_bytes) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="dim text-center">Nothing mounted</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
