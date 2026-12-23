{{-- Drive health on the dashboard. --}}
@use('App\Support\Bytes')

@if ($disks->isNotEmpty())
    <section class="card">
        <div class="card-head">
            <h2>Disks</h2>
            <a href="{{ route('storage.list') }}" class="link small">Details</a>
        </div>
        @foreach ($disks as $disk)
            <div class="disk-row {{ $disk->present ? '' : 'gone' }}">
                <x-icon name="disk" class="dim"/>
                <div class="flex-1 min-w-0">
                    <div class="font-semibold" style="overflow-wrap:anywhere">{{ $disk->name }}</div>
                    <div class="dim small num">
                        {{ Bytes::format($disk->size_bytes, 0) }}@if ($disk->temperature !== null), <span class="{{ $disk->temperature >= 50 ? 'tone-bad font-semibold' : '' }}">{{ number_format($disk->temperature, 0) }} °C</span>@endif
                    </div>
                </div>
                <x-disk-status :disk="$disk"/>
            </div>
        @endforeach
    </section>
@endif
