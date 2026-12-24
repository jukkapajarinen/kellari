@extends('layouts.app')

@section('title', 'Shares')

@use('App\Nas\Share')

@section('content')
    {{--
        One form for every share and one to add a share, shown further down. Each
        has a form_id so that, after a validation error, only the form that was
        submitted gets its old input back.
    --}}
    @foreach ([...$shares->where('managed', true), null] as $share)
        @php
            $formId = $share ? "share-{$share->id}" : 'share-new';
            $useOld = old('form_id') === $formId;
            $value = fn (string $field, $default = null) => $useOld ? old($field) : ($share?->{$field} ?? $default);
            $checked = fn (string $field, bool $default = false) => $useOld ? (bool) old($field) : (bool) ($share?->{$field} ?? $default);
            $protocol = $value('protocol', 'smb');
            $media = $useOld ? (array) old('dlna_media') : str_split($share?->dlna_media ?? implode('', array_keys(Share::MEDIA)));
        @endphp

        @push($formId)
        <form method="POST" action="{{ $share ? route('shares.update', $share->id) : route('shares.store') }}" class="add-form">
            @csrf
            @if ($share)
                @method('PATCH')
            @endif
            <input type="hidden" name="form_id" value="{{ $formId }}">

            <input type="text" name="name" value="{{ $value('name') }}" placeholder="Name" aria-label="Name" required maxlength="80" class="input grow">
            <input type="text" name="path" value="{{ $value('path') }}" placeholder="{{ rtrim($storageRoots[0] ?? '/srv', '/') }}/media" aria-label="Folder" title="A folder inside {{ implode(', ', $storageRoots) }}" required class="input grow mono">
            <input type="text" name="comment" value="{{ $value('comment') }}" placeholder="Description (optional)" aria-label="Description" maxlength="255" class="input grow">

            <div class="flex flex-wrap items-center gap-3 w-full">
                <div class="segments" role="radiogroup" aria-label="Share over">
                    @foreach (['smb' => 'Windows, macOS', 'nfs' => 'Linux', 'dlna' => 'TVs, media players', 'sftp' => 'FileZilla, WinSCP, phone apps'] as $key => $title)
                        <label title="{{ $title }}">
                            <input type="radio" name="protocol" value="{{ $key }}" required @checked($protocol === $key)
                                data-protocol>
                            {{ strtoupper($key) }}
                            @if ($setupProblems[$key])
                                <span class="mark" title="{{ $setupProblems[$key] }}">!</span>
                            @endif
                        </label>
                    @endforeach
                </div>

                {{-- Only the chosen protocol's options are visible; the server ignores the others. --}}
                <label class="check option" data-protocols="smb" title="Empty: any Samba user. Use @group for groups." @if ($protocol !== 'smb') hidden @endif>
                    <span class="dim">Users</span>
                    <input type="text" name="smb_valid_users" value="{{ $value('smb_valid_users') }}" placeholder="jukka, @kellari" class="input mono">
                </label>
                <label class="check option" data-protocols="nfs" title="Hosts or networks that may connect" @if ($protocol !== 'nfs') hidden @endif>
                    <span class="dim">Hosts</span>
                    <input type="text" name="nfs_clients" value="{{ $value('nfs_clients') }}" placeholder="192.168.1.0/24" class="input mono">
                </label>
                <label class="check option" data-protocols="sftp" title="Empty: every user of this machine. They log in with their own password." @if ($protocol !== 'sftp') hidden @endif>
                    <span class="dim">Users</span>
                    <input type="text" name="sftp_users" value="{{ $value('sftp_users') }}" placeholder="Everyone" class="input mono">
                </label>
                <label class="check" data-protocols="smb" title="Without a password" @if ($protocol !== 'smb') hidden @endif>
                    <input type="hidden" name="smb_guest" value="0">
                    <input type="checkbox" name="smb_guest" value="1" @checked($checked('smb_guest'))>
                    Guests
                </label>
                <label class="check" data-protocols="smb nfs sftp" @if ($protocol === 'dlna') hidden @endif>
                    <input type="hidden" name="read_only" value="0">
                    <input type="checkbox" name="read_only" value="1" @checked($checked('read_only'))>
                    Read-only
                </label>
                @foreach (Share::MEDIA as $kind => $label)
                    <label class="check" data-protocols="dlna" title="What players see. Nothing ticked: everything." @if ($protocol !== 'dlna') hidden @endif>
                        <input type="checkbox" name="dlna_media[]" value="{{ $kind }}" @checked(in_array($kind, $media, true))>
                        {{ $label }}
                    </label>
                @endforeach
                <span data-protocols="dlna" @if ($protocol !== 'dlna') hidden @endif class="dim small option">Open to everyone on the network</span>

                <button type="submit" class="btn ml-auto">{{ $share ? __('Save Share') : __('Add Share') }}</button>
            </div>
        </form>
        @endpush
    @endforeach

    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1>Shares</h1>
        <form method="POST" action="{{ route('shares.apply') }}">
            @csrf
            <button type="submit" class="btn ghost">
                {{ __('Re-apply Config') }}
            </button>
        </form>
    </div>

    <div class="card scroll">
        <table class="tbl tall">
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
                            @if ($share->problem)
                                <span class="mark" title="{{ $share->problem }}">!</span>
                            @endif
                            @if ($share->comment)
                                <span class="dim small ml-1">{{ $share->comment }}</span>
                            @endif
                            @if ($share->problem)
                                <div class="tone-bad small">{{ $share->problem }}</div>
                            @endif
                        </td>
                        <td>
                            <span class="mono">{{ $share->path }}</span>
                        </td>
                        <td>
                            {{ $share->access }}
                            @if ($share->read_only && $share->protocol !== 'dlna')
                                <span class="pill dim">Read-only</span>
                            @endif
                        </td>
                        <td class="mono">
                            {{ $share->address(request()->getHost()) }}
                        </td>
                        <td class="r space-x-3 whitespace-nowrap">
                            @if (! $share->managed)
                                <span class="dim small" title="Not made in Kellari, so it is only shown here">System</span>
                            @else
                            <button type="button" data-toggle="share-edit-{{ $share->id }}" class="link">Edit</button>
                            <form method="POST" action="{{ route('shares.destroy', $share->id) }}" class="inline" data-confirm="Stop sharing {{ $share->name }}? The files in the folder are kept.">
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
                            @stack("share-{$share->id}")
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
        @stack('share-new')
    </div>
@endsection
