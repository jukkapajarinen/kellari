@extends('layouts.app')

@section('title', 'Files')

@use('App\Support\Bytes')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1>Files</h1>
        <div class="flex flex-wrap items-center gap-3">
            <label class="search">
                <input type="search" data-filter="fileList" placeholder="Filter shares" aria-label="Filter shares" autocomplete="off">
                <svg class="icon" aria-hidden="true"><use href="/icons.svg#search"/></svg>
            </label>
            <a href="{{ route('trash.list') }}" class="btn ghost">Trash @if ($trashCount)<span class="dim num">{{ $trashCount }}</span>@endif</a>
        </div>
    </div>

    <div class="card scroll">
        <table class="tbl tall files" id="fileList">
            <thead><tr><th>Share</th><th class="r">Size</th><th>Contents</th><th>Folder</th></tr></thead>
            <tbody>
                @forelse ($shares as $share)
                    @php $row = $totals[$share->id]; @endphp
                    <tr class="row">
                        <td><a href="{{ route('files.show', ['folder' => $share->path]) }}" class="file"><svg class="icon tone-cool" aria-hidden="true"><use href="/icons.svg#share"/></svg><span>{{ $share->name }}</span></a></td>
                        <td class="r num dim whitespace-nowrap">{{ isset($row['size']) ? Bytes::format($row['size']) : '' }}</td>
                        <td class="num {{ $row ? 'dim' : 'tone-bad' }}">{{ $row['counts'] ?? ($mounted->contains($share) ? "Can't be read" : 'Drive not mounted') }}</td>
                        <td class="dim mono">{{ $share->path }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="dim text-center"><a href="{{ route('shares.list') }}" class="link">Add a share</a> first</td></tr>
                @endforelse
            </tbody>
            <tfoot class="dim num">
                <tr>
                    <td>{{ $shares->count() }} {{ Str::plural('share', $shares->count()) }}</td>
                    <td class="r whitespace-nowrap" title="Without subfolders">{{ Bytes::format($total['size']) }}</td>
                    <td>{{ $total['counts'] }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
@endsection
