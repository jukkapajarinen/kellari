{{--
    Add/edit form for one share. $share is null for the add form. Every form
    on the page carries a form_id so that, after a validation error, only the
    form that was submitted gets its old input back.
--}}
@php
    $formId = $share ? "share-{$share->id}" : 'share-new';
    $useOld = old('form_id') === $formId;
    $value = fn (string $field, $default = null) => $useOld ? old($field) : ($share?->{$field} ?? $default);
    $checked = fn (string $field, bool $default = false) => $useOld ? (bool) old($field) : (bool) ($share?->{$field} ?? $default);
    $protocol = $value('protocol', 'smb');
@endphp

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
            @foreach (['smb' => 'Windows, macOS', 'nfs' => 'Linux', 'dlna' => 'TVs, media players'] as $key => $title)
                <label title="{{ $title }}">
                    <input type="radio" name="protocol" value="{{ $key }}" required @checked($protocol === $key)
                        onchange="this.form.querySelectorAll('[data-protocols]').forEach(el => el.hidden = ! el.dataset.protocols.split(' ').includes(this.value))">
                    {{ strtoupper($key) }}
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
        <label class="check" data-protocols="smb" title="Without a password" @if ($protocol !== 'smb') hidden @endif>
            <input type="hidden" name="smb_guest" value="0">
            <input type="checkbox" name="smb_guest" value="1" @checked($checked('smb_guest'))>
            Guests
        </label>
        <label class="check" data-protocols="smb nfs" @if ($protocol === 'dlna') hidden @endif>
            <input type="hidden" name="read_only" value="0">
            <input type="checkbox" name="read_only" value="1" @checked($checked('read_only'))>
            Read-only
        </label>
        <span data-protocols="dlna" @if ($protocol !== 'dlna') hidden @endif class="dim small option">Open to everyone on the network</span>

        <button type="submit" class="btn ml-auto">{{ $share ? __('Save Share') : __('Add Share') }}</button>
    </div>
</form>
