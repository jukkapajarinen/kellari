@extends('layouts.app')

@section('title', 'Dashboard')

@use('App\Nas\Share')
@use('App\Support\Bytes')
@use('Illuminate\Support\Carbon')
@inject('files', 'App\Services\FileBrowser')
@inject('updates', 'App\Services\Updates')

@section('content')
    <div class="relative flex flex-wrap items-center justify-between gap-3">
        <h1>Dashboard</h1>
        <div class="small text-right space-y-1">
            <div class="dim num">{{ $lastUpdate->format('d.m.Y - H:i') }}</div>
            {{-- Whether apt has package updates. --}}
            @php
                $found = $updates->available();
                $packages = collect($found)->sortByDesc('security');
                $security = $packages->where('security', true)->count();
            @endphp

            @if ($found === null)
                <div class="dim">Updates not checked</div>
            @elseif ($packages->isEmpty())
                <div class="tone-ok">System up to date</div>
            @else
                <details class="updates">
                    <summary class="{{ $security ? 'tone-bad' : 'tone-warn' }}">{{ $packages->count() }} {{ Str::plural('update', $packages->count()) }} available<svg class="icon turn" aria-hidden="true"><use href="/icons.svg#chevron"/></svg></summary>
                    <div class="menu card">
                        @if ($security)
                            <p class="tone-bad">{{ $security }} for security</p>
                        @endif
                        <ul>
                            @foreach ($packages as $package)
                                <li><span class="{{ $package['security'] ? 'tone-bad' : '' }}">{{ $package['name'] }}</span> <span class="dim">{{ $package['from'] }} → {{ $package['to'] }}</span></li>
                            @endforeach
                        </ul>
                        <p class="dim">Install with: <span class="select-all">sudo apt update && sudo apt upgrade</span></p>
                    </div>
                </details>
            @endif
        </div>
    </div>

    @if ($shares->isEmpty() && $disks->isEmpty() && $cameras->isEmpty() && $sensors->isEmpty())
        <div class="card p-8 text-center dim">Nothing shown here</div>
    @endif

    <div class="flow">
        {{-- Shares, each with the usage of the filesystem it lives on. --}}
        @foreach ($shares as $share)
            @php $volume = $share->volume; @endphp
            <section class="card">
                <div class="card-head">
                    <div class="min-w-0">
                        <h2><a href="{{ route('files.show', ['folder' => $share->path]) }}" class="hover:underline">{{ $share->name }}</a>
                            @if ($problem = $volume && ! $volume->present ? 'Drive not mounted' : $share->problem)
                                <span class="mark" title="{{ $problem }}">!</span>
                            @endif
                        </h2>
                        <div class="dim mono">{{ $share->path }}</div>
                        @if ($share->comment)
                            <div class="dim small">{{ $share->comment }}</div>
                        @endif
                    </div>
                    <span class="pill tone-cool">{{ Share::PROTOCOLS[$share->protocol] }}</span>
                </div>
                <div class="card-body share-body">
                    @if ($volume?->present)
                        @php $tone = $volume->used_percent >= 90 ? 'tone-bad' : ($volume->used_percent >= 75 ? 'tone-warn' : ''); @endphp
                        <div class="num">
                            <div class="display text-2xl font-semibold {{ $tone }}">{{ number_format($volume->used_percent, 0) }}%</div>
                            <div class="small dim">{{ Bytes::format($volume->used_bytes) }} used</div>
                            <div class="small">{{ Bytes::format($volume->available_bytes) }} free</div>
                            <div class="small dim">of {{ Bytes::format($volume->size_bytes) }}</div>
                        </div>
                    @elseif ($volume)
                        <div class="tone-bad flex items-center gap-2"><svg class="icon" aria-hidden="true"><use href="/icons.svg#warning"/></svg>Drive not mounted</div>
                    @else
                        <div class="dim">No usage data yet</div>
                    @endif
                    {{-- Without its drive, the folder would list whatever is below the mount point. --}}
                    @unless ($volume && ! $volume->present)
                        {{-- What is directly inside $share's folder. --}}
                        @php
                            $limit = 12;
                            $entries = $files->list($share->path);
                            $total = $entries ? $files->totals($entries) : null;
                        @endphp

                        @if ($entries === null)
                            <p class="listing dim small">Folder can't be read</p>
                        @elseif ($entries === [])
                            <p class="listing dim small">Empty</p>
                        @else
                            <ul class="listing small">
                                @foreach (array_slice($entries, 0, $limit) as $entry)
                                    <li title="{{ $entry['name'] }}">
                                        <svg class="icon {{ $entry['directory'] ? 'tone-cool' : 'dim' }}" aria-hidden="true"><use href="/icons.svg#{{ $entry['directory'] ? 'share' : 'file' }}"/></svg>
                                        @if ($entry['directory'])
                                            <a href="{{ route('files.show', ['folder' => $entry['path']]) }}" class="truncate hover:underline">{{ $entry['name'] }}</a>
                                        @else
                                            <span class="truncate">{{ $entry['name'] }}</span>
                                        @endif
                                        <span class="when dim num">{{ $entry['directory'] ? Carbon::createFromTimestamp($entry['modified'], config('app.timezone'))->format('d.m.Y') : Bytes::format($entry['size']) }}</span>
                                    </li>
                                @endforeach
                                <li class="total dim num">
                                    <span class="truncate" title="Without subfolders">{{ $total['counts'] }}{{ $total['size'] !== null ? ', '.Bytes::format($total['size']) : '' }}</span>
                                    @if (count($entries) > $limit)
                                        <a href="{{ route('files.show', ['folder' => $share->path]) }}" class="link when">{{ number_format(count($entries) - $limit) }} more</a>
                                    @endif
                                </li>
                            </ul>
                        @endif
                    @endunless
                </div>
                <dl class="card-body facts share-facts">
                    <div><dt>Access</dt><dd>{{ $share->access }}{{ $share->read_only && $share->protocol !== 'dlna' ? ', read-only' : '' }}</dd></div>
                    <div><dt>Connect</dt><dd class="mono">{{ $share->address(request()->getHost()) }}</dd></div>
                </dl>
            </section>
        @endforeach
        {{-- Drive health. --}}
        @if ($disks->isNotEmpty())
            <section class="card">
                <div class="card-head">
                    <h2>
                        Disks
                        @if ($problems = $disks->whereIn('status', ['failing', 'warning'])->count())
                            <span class="mark" title="{{ $problems }} with problems">!</span>
                        @endif
                    </h2>
                    <a href="{{ route('storage.list') }}" class="link small">Details</a>
                </div>
                @foreach ($disks as $disk)
                    <div class="disk-row">
                        <svg class="icon dim" aria-hidden="true"><use href="/icons.svg#disk"/></svg>
                        <div class="flex-1 min-w-0">
                            <div class="font-semibold">
                                {{ basename($disk->path) }}
                                @if (in_array($disk->status, ['failing', 'warning'], true))
                                    <span class="mark" title="{{ $disk->status === 'failing' ? 'The drive says it is failing' : $disk->bad_sectors.' bad sectors' }}">!</span>
                                @endif
                            </div>
                            @if ($disk->model)
                                <div class="dim small truncate" title="{{ $disk->model }}">{{ $disk->model }}</div>
                            @endif
                            <div class="dim small num">
                                {{ Bytes::format($disk->size_bytes, 0) }}@if ($disk->temperature !== null), <span class="{{ $disk->temperature >= 50 ? 'tone-bad font-semibold' : '' }}">{{ number_format($disk->temperature, 0) }} °C</span>@endif
                            </div>
                        </div>
                        <span class="pill {{ $disk->tone }}">{{ $disk->health }}</span>
                    </div>
                @endforeach
            </section>
        @endif

        @foreach ($cameras as $camera)
            <div class="card">
                <div class="card-head">
                    <h3>
                        {{ $camera->name }}
                        @if ($camera->failing)
                            <span class="mark" title="No picture since {{ $camera->snapshot_captured_at?->format('d.m.Y - H:i') }}">!</span>
                        @endif
                    </h3>
                    <span class="dim mono">{{ $camera->ip_address }}</span>
                </div>
                <div class="shot">
                    <img src="{{ route('cameras.feed', $camera) }}" alt="{{ $camera->name }}" loading="lazy" class="w-full h-full object-contain">
                </div>
                <div class="card-foot dim small num">{{ $camera->snapshot_captured_at?->format('d.m.Y - H:i:s') }}</div>
            </div>
        @endforeach

        @foreach ($sensors as $sensor)
            @php
                $latest = $sensor->data->last();
                $tempTone = fn ($value) => $value >= 28 ? 'tone-bad' : ($value <= 15 ? 'tone-cool' : '');
                $batteryTone = fn ($value) => $value <= 20 ? 'tone-bad' : ($value <= 50 ? 'tone-warn' : 'tone-ok');

                // Temperature history as a 100 x 30 line, oldest reading on the left.
                $temperatures = $sensor->data->pluck('temperature')->values();
                $low = $temperatures->min();
                $range = max($temperatures->max() - $low, 1);
                $points = $temperatures->map(fn ($t, $i) => round($i / max($temperatures->count() - 1, 1) * 100, 1).','.round(27 - ($t - $low) / $range * 24, 1))->implode(' ');
            @endphp
            <div class="card">
                <div class="card-head">
                    <h3>
                        {{ $sensor->name }}
                        @if ($sensor->failing)
                            <span class="mark" title="No readings since {{ $latest->created_at->format('d.m.Y - H:i') }}">!</span>
                        @endif
                    </h3>
                    <span class="dim mono">{{ $sensor->mac }}</span>
                </div>
                <dl class="card-body grid grid-cols-3 gap-2" style="padding-bottom:.5rem">
                    <div class="stat"><dt>Temp</dt><dd class="display text-2xl num {{ $tempTone($latest->temperature) }}">{{ number_format($latest->temperature, 1) }}°</dd></div>
                    <div class="stat"><dt>Humidity</dt><dd class="display text-2xl num tone-cool">{{ number_format($latest->humidity, 0) }}%</dd></div>
                    <div class="stat"><dt>Battery</dt><dd class="display text-2xl num {{ $batteryTone($latest->battery) }}">{{ $latest->battery }}%</dd></div>
                </dl>
                {{-- A nearly flat line says nothing and only takes up space. --}}
                @if ($temperatures->max() - $low >= 0.5)
                    <svg class="spark" viewBox="0 0 100 30" preserveAspectRatio="none" role="img" aria-label="Temperature history, {{ number_format($low, 1) }}° to {{ number_format($temperatures->max(), 1) }}°">
                        <polygon points="0,30 {{ $points }} 100,30"/>
                        <polyline points="{{ $points }}"/>
                    </svg>
                @endif
                <div class="scroll">
                    <table class="tbl tight num">
                        <thead><tr><th>Time</th><th class="r">Temp</th><th class="r">Humidity</th><th class="r">Battery</th></tr></thead>
                        <tbody>
                            @foreach ($sensor->data->reverse()->take(5) as $point)
                                <tr class="row">
                                    <td class="dim">{{ $point->created_at->format('d.m.Y H:i') }}</td>
                                    <td class="r {{ $tempTone($point->temperature) }}">{{ number_format($point->temperature, 1) }}°</td>
                                    <td class="r tone-cool">{{ number_format($point->humidity, 0) }}%</td>
                                    <td class="r {{ $batteryTone($point->battery) }}">{{ $point->battery }}%</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Sensors and cameras are refreshed every minute. --}}
    <script nonce="{{ $nonce }}">setTimeout(() => location.reload(), 60000)</script>
@endsection
