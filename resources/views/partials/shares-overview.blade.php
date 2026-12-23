{{-- Shares on the dashboard, each with the usage of the filesystem it lives on. --}}
@use('App\Models\Share')
@use('App\Support\Bytes')

@foreach ($shares as $share)
    @php $volume = $share->volume; @endphp
    <section class="card">
        <div class="card-head">
            <div class="min-w-0">
                <h2><a href="{{ route('files.show', ['folder' => $share->path]) }}" class="hover:underline">{{ $share->name }}</a></h2>
                <div class="dim mono">{{ $share->path }}</div>
            </div>
            <x-pill :tone="$share->protocol ? 'cool' : 'dim'">{{ Share::PROTOCOLS[$share->protocol] ?? 'Not shared' }}</x-pill>
        </div>
        <div class="card-body share-body">
            @if ($volume?->present)
                @php $tone = $volume->used_percent >= 90 ? 'tone-bad' : ($volume->used_percent >= 75 ? 'tone-warn' : ''); @endphp
                <div class="num">
                    <div class="display text-2xl font-semibold {{ $tone }}">{{ number_format($volume->used_percent, 0) }}%</div>
                    <div class="small dim">{{ Bytes::format($volume->used_bytes) }} used</div>
                    <div class="small">{{ Bytes::format($volume->available_bytes) }} free</div>
                </div>
            @elseif ($volume)
                <div class="tone-bad flex items-center gap-2"><x-icon name="warning"/>Drive not mounted</div>
            @else
                <div class="dim">No usage data yet</div>
            @endif
            {{-- Without its drive, the folder would list whatever is below the mount point. --}}
            @unless ($volume && ! $volume->present)
                @include('partials.share-listing')
            @endunless
        </div>
    </section>
@endforeach
