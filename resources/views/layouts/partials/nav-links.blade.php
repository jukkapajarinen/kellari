{{-- Main navigation, shared by the desktop bar and the mobile menu. --}}
<x-nav-link route="dashboard" icon="dashboard">{{ __('Dashboard') }}</x-nav-link>
<x-nav-link route="storage.list" icon="disk">
    {{ __('Storage') }}
    @if ($storageProblemCount > 0)
        <span class="tone-bad font-bold">(!)</span>
    @endif
</x-nav-link>
<x-nav-link route="shares.list" icon="share">{{ __('Shares') }} <span class="dim num">{{ $shareCount }}</span></x-nav-link>
<x-nav-link route="files.show" icon="file">{{ __('Files') }}</x-nav-link>
@if (config('kellari.modules.sensors'))
    <x-nav-link route="sensors.list" icon="sensor">{{ __('Sensors') }} <span class="dim num">{{ $sensorCount }}</span></x-nav-link>
@endif
@if (config('kellari.modules.cameras'))
    <x-nav-link route="cameras.list" icon="camera">{{ __('Cameras') }} <span class="dim num">{{ $cameraCount }}</span></x-nav-link>
@endif
