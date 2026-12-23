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
        <h3>{{ $sensor->name }}</h3>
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
                        <td class="dim">{{ $point->created_at->format('d.m.Y - H:i:s') }}</td>
                        <td class="r {{ $tempTone($point->temperature) }}">{{ number_format($point->temperature, 1) }}°</td>
                        <td class="r tone-cool">{{ number_format($point->humidity, 0) }}%</td>
                        <td class="r {{ $batteryTone($point->battery) }}">{{ $point->battery }}%</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
