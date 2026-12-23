@extends('layouts.app')

@section('title', 'Sensors')

@section('content')
    <h1>Sensors</h1>

    @include('partials.flash')

    <div class="card scroll">
        <table class="tbl">
            <thead>
                <tr>
                    <th>Order</th>
                    <th>Name</th>
                    <th>MAC Address</th>
                    <th>Last Read</th>
                    <th class="r">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($sensors as $sensor)
                    <tr class="row">
                        <td>
                            <div class="flex items-center gap-1.5">
                                <form method="POST" action="{{ route('sensors.move-up', $sensor) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn ghost square" @if ($loop->first) disabled @endif title="Move up">&uarr;</button>
                                </form>
                                <form method="POST" action="{{ route('sensors.move-down', $sensor) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn ghost square" @if ($loop->last) disabled @endif title="Move down">&darr;</button>
                                </form>
                            </div>
                        </td>
                        <td>
                            <input type="text" name="name" form="sensor-update-{{ $sensor->id }}" value="{{ $sensor->name }}" class="input">
                        </td>
                        <td>
                            <input type="text" name="mac" form="sensor-update-{{ $sensor->id }}" value="{{ $sensor->mac }}" class="input mono">
                        </td>
                        <td class="num {{ !$sensor->latestData || $sensor->latestData->created_at->lt(now()->subMinutes(5)) ? 'tone-bad' : 'dim' }}">
                            @php $log = $logEntries[$sensor->mac] ?? []; @endphp
                            <span class="border-b border-dotted cursor-help" title="{{ $log ? implode("\n", $log) : 'No log entries found for this MAC.' }}">
                                {{ $sensor->latestData ? $sensor->latestData->created_at->format('d.m.Y - H:i:s') : 'Never' }}
                            </span>
                        </td>
                        <td class="r space-x-3 whitespace-nowrap">
                            <button type="submit" form="sensor-update-{{ $sensor->id }}" class="link">Save</button>
                            <form method="POST" action="{{ route('sensors.destroy', $sensor) }}" class="inline" onsubmit="return confirm('Delete this sensor? This cannot be undone.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="link danger">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="dim text-center">No sensors yet — add one below.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card">
        <form method="POST" action="{{ route('sensors.store') }}" class="add-form">
            @csrf
            <input type="text" name="name" placeholder="Name" class="input grow" value="{{ old('name') }}" required>
            <input type="text" name="mac" placeholder="MAC Address" class="input grow mono" value="{{ old('mac') }}" required>
            <button type="submit" class="btn">
                {{ __('Add Sensor') }}
            </button>
        </form>
    </div>

    @foreach ($sensors as $sensor)
        <form id="sensor-update-{{ $sensor->id }}" method="POST" action="{{ route('sensors.update', $sensor) }}" class="hidden">
            @csrf
            @method('PATCH')
        </form>
    @endforeach
@endsection
