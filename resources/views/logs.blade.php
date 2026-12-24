@extends('layouts.app')

@section('title', 'Logs')

@section('content')
    <h1>Logs</h1>

    <div class="card scroll">
        <table class="tbl logs">
            <thead><tr><th>Time</th><th>User</th><th>Action</th><th>From</th></tr></thead>
            <tbody>
                @forelse ($entries as $entry)
                    <tr class="row">
                        <td class="num dim whitespace-nowrap">{{ now()->setTimestamp($entry['time'])->format('d.m.Y - H:i:s') }}</td>
                        <td class="whitespace-nowrap">{{ $entry['user'] ?? '' }}</td>
                        <td class="what {{ ($entry['failed'] ?? false) ? 'tone-bad' : '' }}">{{ $entry['action'] }}</td>
                        <td class="num dim whitespace-nowrap">{{ $entry['from'] ?? '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="dim text-center">Nothing logged {{ $page > 1 ? 'on this page' : 'yet' }}</td></tr>
                @endforelse
            </tbody>
            <tfoot class="dim num">
                <tr>
                    <td colspan="2">{{ $total }} {{ Str::plural('action', $total) }}</td>
                    <td colspan="2" class="r space-x-3 whitespace-nowrap">
                        @if ($page > 1)
                            <a href="{{ route('logs.list', ['page' => min($page - 1, $pages)]) }}" class="link">Newer</a>
                        @endif
                        @if ($pages > 1)
                            <span>{{ $page }} / {{ $pages }}</span>
                        @endif
                        @if ($page < $pages)
                            <a href="{{ route('logs.list', ['page' => $page + 1]) }}" class="link">Older</a>
                        @endif
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
@endsection
