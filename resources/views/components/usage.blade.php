{{-- Used space as a bar: mint, amber from 75 %, red from 90 %. --}}
@props(['percent', 'label' => 'Used space'])
@php $tone = $percent >= 90 ? 'bad' : ($percent >= 75 ? 'warn' : 'ok'); @endphp
<div class="bar tone-{{ $tone }}" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}" aria-label="{{ $label }}">
    <i style="width: {{ min(100, $percent) }}%"></i>
</div>
