{{-- What is directly inside $share's folder. --}}
@inject('files', 'App\Services\FileBrowser')
@php
    $limit = 5;
    $entries = $files->list($share->path);
@endphp

@if ($entries === null)
    <p class="listing dim small">Folder can't be read</p>
@elseif ($entries === [])
    <p class="listing dim small">Empty</p>
@else
    <ul class="listing small">
        @foreach (array_slice($entries, 0, $limit) as $entry)
            <li title="{{ $entry['name'] }}">
                <x-icon :name="$entry['directory'] ? 'share' : 'file'" :class="$entry['directory'] ? 'tone-cool' : 'dim'"/>
                @if ($entry['directory'])
                    <a href="{{ route('files.show', ['folder' => $entry['path']]) }}" class="truncate hover:underline">{{ $entry['name'] }}</a>
                @else
                    <span class="truncate">{{ $entry['name'] }}</span>
                @endif
            </li>
        @endforeach
        @if (count($entries) > $limit)
            <li><a href="{{ route('files.show', ['folder' => $share->path]) }}" class="link">{{ number_format(count($entries) - $limit) }} more</a></li>
        @endif
    </ul>
@endif
