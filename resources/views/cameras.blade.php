@extends('layouts.app')

@section('title', 'Cameras')

@section('content')
    <h1>Cameras</h1>

    <div class="card scroll">
        <table class="tbl">
            <thead>
                <tr>
                    <th>Order</th>
                    <th>Name</th>
                    <th>Stream URL</th>
                    <th>Max Width</th>
                    <th>Quality</th>
                    <th>Last Read</th>
                    <th class="r">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($cameras as $camera)
                    <tr class="row">
                        <td>
                            <div class="flex items-center gap-1.5">
                                <form method="POST" action="{{ route('cameras.move-up', $camera) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn ghost square" @if ($loop->first) disabled @endif title="Move up">&uarr;</button>
                                </form>
                                <form method="POST" action="{{ route('cameras.move-down', $camera) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn ghost square" @if ($loop->last) disabled @endif title="Move down">&darr;</button>
                                </form>
                            </div>
                        </td>
                        <td>
                            <input type="text" name="name" form="camera-update-{{ $camera->id }}" value="{{ $camera->name }}" class="input">
                        </td>
                        <td>
                            <div class="relative">
                                <input type="password" name="stream_url" form="camera-update-{{ $camera->id }}" value="{{ $camera->stream_url }}" class="input pr-8 mono">
                                <button type="button" tabindex="-1" title="Show/hide stream URL" data-reveal class="absolute right-2 top-1/2 transform -translate-y-1/2 dim">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0Z" />
                                    </svg>
                                </button>
                            </div>
                        </td>
                        <td>
                            <input type="number" name="max_width" form="camera-update-{{ $camera->id }}" value="{{ $camera->max_width }}" min="1" class="input w-24">
                        </td>
                        <td>
                            <input type="number" name="quality" form="camera-update-{{ $camera->id }}" value="{{ $camera->quality }}" min="2" max="31" class="input w-20">
                        </td>
                        <td class="num whitespace-nowrap {{ $camera->failing ? 'tone-bad' : 'dim' }}">
                            @php $log = $logEntries["camera {$camera->name}"] ?? []; @endphp
                            <span class="border-b border-dotted cursor-help" title="{{ $log ? implode("\n", $log) : 'No log entries found for this camera.' }}">
                                {{ $camera->has_snapshot ? $camera->snapshot_captured_at->format('d.m.Y - H:i:s') : 'Never' }}
                            </span>
                            @if ($camera->failing && $log && str_contains($log[0], $failed = "Failed to capture snapshot for camera {$camera->name}: "))
                                <div class="small whitespace-normal">{{ Str::after($log[0], $failed) }}</div>
                            @endif
                        </td>
                        <td class="r space-x-3 whitespace-nowrap">
                            <button type="submit" form="camera-update-{{ $camera->id }}" class="link">Save</button>
                            <form method="POST" action="{{ route('cameras.destroy', $camera) }}" class="inline" data-confirm="Delete this camera? This cannot be undone.">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="link danger">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="dim text-center">No cameras yet — add one below.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card">
        <form method="POST" action="{{ route('cameras.store') }}" class="add-form">
            @csrf
            <input type="text" name="name" placeholder="Name" class="input grow" value="{{ old('name') }}" required>
            <input type="text" name="stream_url" placeholder="Stream URL" class="input grow mono" value="{{ old('stream_url') }}" required>
            <input type="number" name="max_width" placeholder="Max Width" min="1" class="input w-28" value="{{ old('max_width', 960) }}" required>
            <input type="number" name="quality" placeholder="Quality" min="2" max="31" class="input w-24" value="{{ old('quality', 5) }}" required>
            <button type="submit" class="btn">
                {{ __('Add Camera') }}
            </button>
        </form>
    </div>

    @foreach ($cameras as $camera)
        <form id="camera-update-{{ $camera->id }}" method="POST" action="{{ route('cameras.update', $camera) }}" class="hidden">
            @csrf
            @method('PATCH')
        </form>
    @endforeach
@endsection
