@extends('layouts.app')

@section('title', 'Shares')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1>Shares</h1>
        <form method="POST" action="{{ route('shares.apply') }}">
            @csrf
            <button type="submit" class="btn ghost">
                {{ __('Re-apply Config') }}
            </button>
        </form>
    </div>

    @include('partials.flash')

    <div class="card scroll">
        <table class="tbl">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Folder</th>
                    <th>Access</th>
                    <th>Connect with</th>
                    <th class="r">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($shares as $share)
                    @php $editing = old('form_id') === "share-{$share->id}"; @endphp
                    <tr class="row">
                        <td>
                            <a href="{{ route('files.show', ['folder' => $share->path]) }}" class="font-semibold hover:underline">{{ $share->name }}</a>
                            @if ($share->comment)
                                <span class="dim small ml-1">{{ $share->comment }}</span>
                            @endif
                        </td>
                        <td>
                            <span class="mono">{{ $share->path }}</span>
                            @unless (is_dir($share->path))
                                <x-pill tone="bad">Not found</x-pill>
                            @endunless
                        </td>
                        <td>
                            {{ match ($share->protocol) {
                                'smb' => $share->smb_guest ? 'Guests' : ($share->smb_valid_users ?: 'Any Samba user'),
                                'nfs' => $share->nfs_clients,
                                'dlna' => 'Everyone',
                            } }}
                            @if ($share->read_only && $share->protocol !== 'dlna')
                                <x-pill>Read-only</x-pill>
                            @endif
                        </td>
                        <td class="mono">
                            {{ match ($share->protocol) {
                                'smb' => 'smb://'.request()->getHost().'/'.rawurlencode($share->name),
                                'nfs' => request()->getHost().':'.$share->path,
                                'dlna' => 'DLNA: '.config('kellari.dlna.name'),
                            } }}
                        </td>
                        <td class="r space-x-3 whitespace-nowrap">
                            @if (! $share->managed)
                                <span class="dim small" title="Not made in Kellari, so it is only shown here">System</span>
                            @else
                            <button type="button" onclick="document.getElementById('share-edit-{{ $share->id }}').toggleAttribute('hidden')" class="link">Edit</button>
                            <form method="POST" action="{{ route('shares.destroy', $share->id) }}" class="inline" onsubmit="return confirm('Stop sharing {{ e($share->name) }}? The files in the folder are kept.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="link danger">Delete</button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @if ($share->managed)
                    <tr id="share-edit-{{ $share->id }}" @unless ($editing) hidden @endunless>
                        <td colspan="5" style="padding:0;background:var(--panel)">
                            @include('partials.share-form', ['share' => $share])
                        </td>
                    </tr>
                    @endif
                @empty
                    <tr>
                        <td colspan="5" class="dim text-center">No shares yet — add one below.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card">
        @include('partials.share-form', ['share' => null])
    </div>
@endsection
