@extends('layouts.app')

@section('title', 'Trash')

@use('App\Support\Bytes')
@use('Illuminate\Support\Carbon')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="crumbs"><a href="{{ route('files.show') }}">Files</a><span aria-current="page">Trash</span></h1>
        @if ($entries->isNotEmpty())
            <form method="POST" action="{{ route('trash.empty') }}" data-confirm="Delete everything in the trash for good? This can't be undone.">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn">Empty Trash</button>
            </form>
        @endif
    </div>

    <div class="card scroll">
        <table class="tbl tall">
            <thead><tr><th>Name</th><th>Was in</th><th class="r">Size</th><th>Deleted</th><th class="r">Actions</th></tr></thead>
            <tbody>
                @forelse ($entries as $entry)
                    @php $query = ['folder' => $entry['root'], 'id' => $entry['id']]; @endphp
                    <tr class="row">
                        <td><span class="file"><svg class="icon {{ $entry['directory'] ? 'tone-cool' : 'dim' }}" aria-hidden="true"><use href="/icons.svg#{{ $entry['directory'] ? 'share' : 'file' }}"/></svg><span>{{ $entry['name'] ?: 'Unknown' }}</span></span></td>
                        <td class="dim mono">{{ $entry['path'] ? dirname($entry['path']) : $entry['root'] }}</td>
                        <td class="r num dim whitespace-nowrap">{{ $entry['directory'] ? '' : Bytes::format($entry['size']) }}</td>
                        <td class="num dim whitespace-nowrap">{{ Carbon::createFromTimestamp($entry['time'], config('app.timezone'))->format('d.m.Y H:i') }}{{ $entry['user'] ? ", {$entry['user']}" : '' }}</td>
                        <td class="r space-x-3 whitespace-nowrap">
                            @if ($entry['name'])
                                <form method="POST" action="{{ route('trash.restore', $query) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="link">Restore</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('trash.destroy', $query) }}" class="inline" data-confirm="Delete {{ $entry['name'] ?: 'this' }} for good? This can't be undone.">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="link danger">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="dim text-center">The trash is empty</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
