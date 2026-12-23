{{-- Everything SMART reported for $disk, folded away below its key figures. --}}
@use('App\Support\Bytes')

@php
    $smart = $disk->smart;
    $test = $smart['self_test'] ?? null;
    $count = fn (?int $value) => $value === null ? null : number_format($value);
    $percent = fn (?int $value) => $value === null ? null : "{$value}%";

    // Label => [value, whether it is a bad sign]. Only what the drive reports is shown.
    $facts = array_filter([
        'Serial' => [$disk->serial, false],
        'Wear used' => [$percent($smart['wear_percent'] ?? null), ($smart['wear_percent'] ?? 0) >= 90],
        'Spare left' => [$percent($smart['spare_percent'] ?? null), ($smart['spare_percent'] ?? 100) <= ($smart['spare_threshold'] ?? 0)],
        'Data written' => [isset($smart['written_bytes']) ? Bytes::format($smart['written_bytes']) : null, false],
        'Data read' => [isset($smart['read_bytes']) ? Bytes::format($smart['read_bytes']) : null, false],
        'Power cycles' => [$count($smart['power_cycles'] ?? null), false],
        'Unsafe shutdowns' => [$count($smart['unsafe_shutdowns'] ?? null), false],
        'Logged errors' => [$count($smart['error_count'] ?? null), false],
        'Firmware' => [$smart['firmware'] ?? null, false],
    ], fn (array $fact) => $fact[0] !== null);
@endphp

@if ($smart)
    <details class="smart">
        <summary><x-icon name="chevron"/>SMART</summary>
        <dl class="card-body facts num">
            @foreach ($facts as $label => [$value, $bad])
                <div><dt>{{ $label }}</dt><dd class="{{ $bad ? 'tone-bad' : '' }}">{{ $value }}</dd></div>
            @endforeach
            <div>
                <dt>Last self-test</dt>
                <dd class="{{ ($test['passed'] ?? null) === false ? 'tone-bad' : '' }}">{{ $test['status'] ?? 'None' }}</dd>
                @if ($test)
                    <dd class="dim">{{ implode(', ', array_filter([$test['type'], $test['hours'] !== null ? 'at '.number_format($test['hours']).' h' : null])) }}</dd>
                @endif
            </div>
        </dl>
        @if ($smart['attributes'])
            <div class="scroll">
                <table class="tbl slim">
                    <thead>
                        <tr><th class="r">ID</th><th>Attribute</th><th class="r">Value</th><th class="r">Worst</th><th class="r">Threshold</th><th class="r">Raw</th><th>Status</th></tr>
                    </thead>
                    <tbody class="num">
                        @foreach ($smart['attributes'] as $attribute)
                            <tr class="row">
                                <td class="r dim">{{ $attribute['id'] }}</td>
                                <td>{{ str_replace('_', ' ', $attribute['name']) }}</td>
                                <td class="r">{{ $attribute['value'] ?? '–' }}</td>
                                <td class="r dim">{{ $attribute['worst'] ?? '–' }}</td>
                                <td class="r dim">{{ $attribute['threshold'] ?? '–' }}</td>
                                <td class="r mono">{{ $attribute['raw'] }}</td>
                                <td>
                                    @switch ($attribute['status'])
                                        @case('failing') <x-pill tone="bad">Failing</x-pill> @break
                                        @case('failed_before') <x-pill tone="warn">Failed before</x-pill> @break
                                        @case('warning') <x-pill tone="warn">Warning</x-pill> @break
                                        @default <span class="dim">OK</span>
                                    @endswitch
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </details>
@endif
