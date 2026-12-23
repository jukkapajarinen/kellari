@props(['disk'])
@php
    [$label, $tone] = [
        'ok' => ['Healthy', 'ok'],
        'warning' => ['Warning', 'warn'],
        'failing' => ['Failing', 'bad'],
        'missing' => ['Missing', 'bad'],
        'unknown' => ['No SMART', 'dim'],
    ][$disk->status];
@endphp
<x-pill :tone="$tone">{{ $label }}</x-pill>
