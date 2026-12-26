@extends('layouts.app')

@use('App\Support\Bytes')
@use('Illuminate\Support\Carbon')

@php
    $root = realpath($share->path);
    $inside = trim(substr($folder, strlen($root)), '/');
    $crumbs = $inside === '' ? [] : explode('/', $inside);
    $canWrite = $writeProblem === null;
@endphp

@section('title', $crumbs ? end($crumbs) : $share->name)

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="crumbs">
            <a href="{{ route('files.show') }}">Files</a>
            @if ($crumbs)
                <a href="{{ route('files.show', ['folder' => $root]) }}">{{ $share->name }}</a>
                @foreach (array_slice($crumbs, 0, -1) as $i => $crumb)
                    <a href="{{ route('files.show', ['folder' => $root.'/'.implode('/', array_slice($crumbs, 0, $i + 1))]) }}">{{ $crumb }}</a>
                @endforeach
            @endif
            <span aria-current="page">{{ $crumbs ? end($crumbs) : $share->name }}</span>
        </h1>
        <div class="flex flex-wrap items-center gap-3">
            @if ($mounted)
                <label class="search">
                    <input type="search" data-filter="fileList" placeholder="Filter this folder" aria-label="Filter this folder" autocomplete="off">
                    <svg class="icon" aria-hidden="true"><use href="/icons.svg#search"/></svg>
                </label>
            @endif
            @if ($canWrite)
                <button type="button" class="btn ghost" id="newFolder" data-action="{{ route('files.create-folder', ['folder' => $folder]) }}">New Folder</button>
                <button type="button" class="btn" id="uploadButton">Upload Files</button>
                {{-- Sent by the script below, for the folder or for one of its rows. --}}
                <form method="POST" id="changeForm" hidden>
                    @csrf
                    <input type="hidden" name="name">
                </form>
                <input type="file" id="uploadInput" multiple hidden>
            @elseif ($mounted)
                <span class="dim small">{{ $writeProblem }}</span>
            @endif
        </div>
    </div>

    @if ($canWrite)
        <section class="card" id="uploads" hidden aria-live="polite">
            <div class="card-head">
                <h2>Uploads</h2>
                <a href="{{ request()->fullUrl() }}" class="link small" id="uploadsReload" hidden>Refresh list</a>
            </div>
            <ul id="uploadList"></ul>
        </section>
    @endif

    @if ($entries === null)
        <div class="note tone-bad"><svg class="icon" aria-hidden="true"><use href="/icons.svg#warning"/></svg><div>{{ $mounted ? "No permission to open this folder" : $writeProblem }}</div></div>
    @else
        <div class="card scroll" id="dropZone">
            <table class="tbl tall files" id="fileList">
                <thead>
                    <tr>
                        @foreach (['name' => 'Name', 'size' => 'Size', 'modified' => 'Modified'] as $key => $label)
                            <th class="{{ $key === 'name' ? '' : 'r' }}" @if ($sort[0] === $key) aria-sort="{{ $sort[1] === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                <a href="{{ route('files.show', ['folder' => $folder, 'sort' => $key, 'order' => $sort[0] === $key && $sort[1] === 'asc' ? 'desc' : 'asc']) }}" class="hover:underline">{{ $label }}{{ $sort[0] === $key ? ($sort[1] === 'asc' ? ' ↑' : ' ↓') : '' }}</a>
                            </th>
                        @endforeach
                        @if ($canWrite)
                            <th class="r">Actions</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    <tr class="row" data-always>
                        <td colspan="{{ $canWrite ? 4 : 3 }}"><a href="{{ route('files.show', $crumbs ? ['folder' => dirname($folder)] : []) }}" class="file" title="Up"><svg class="icon tone-cool" aria-hidden="true"><use href="/icons.svg#share"/></svg><span>..</span></a></td>
                    </tr>
                    @forelse ($entries as $entry)
                        <tr class="row">
                            <td>
                                @if ($entry['directory'])
                                    <a href="{{ route('files.show', ['folder' => $entry['path']]) }}" class="file"><svg class="icon tone-cool" aria-hidden="true"><use href="/icons.svg#share"/></svg><span>{{ $entry['name'] }}</span></a>
                                @elseif (! $entry['file'])
                                    <span class="file"><svg class="icon dim" aria-hidden="true"><use href="/icons.svg#file"/></svg><span class="dim">{{ $entry['name'] }}</span></span>
                                @else
                                    <a href="{{ route('files.download', ['file' => $entry['path']]) }}" class="file" title="Download"><svg class="icon dim" aria-hidden="true"><use href="/icons.svg#file"/></svg><span>{{ $entry['name'] }}</span></a>
                                @endif
                            </td>
                            <td class="r num dim whitespace-nowrap">{{ $entry['directory'] ? '' : Bytes::format($entry['size']) }}</td>
                            <td class="r num dim whitespace-nowrap">{{ Carbon::createFromTimestamp($entry['modified'], config('app.timezone'))->format('d.m.Y H:i') }}</td>
                            @if ($canWrite)
                                @php $query = ['folder' => $folder, 'file' => $entry['name']]; @endphp
                                <td class="r space-x-3 whitespace-nowrap actions" data-name="{{ $entry['name'] }}">
                                    <button type="button" class="link" data-rename="{{ route('files.rename', $query) }}">Rename</button>
                                    <button type="button" class="link danger" data-delete="{{ route('files.delete', $query) }}">Delete</button>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canWrite ? 4 : 3 }}" class="dim text-center">{{ $canWrite ? 'Empty. Drop files here.' : 'Empty' }}</td></tr>
                    @endforelse
                </tbody>
                @if ($total)
                    <tfoot class="dim num">
                        <tr>
                            <td>{{ $total['counts'] }}</td>
                            <td class="r whitespace-nowrap" title="Without subfolders">{{ Bytes::format($total['size']) }}</td>
                            <td></td>
                            @if ($canWrite)
                                <td></td>
                            @endif
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    @endif

    @if ($canWrite)
        <script nonce="{{ $nonce }}">
            (() => {
                const url = @json(route('files.upload'));
                const folder = @json(rawurlencode($folder));
                const headers = { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' };
                const PIECE = 4 * 1024 * 1024; // Below PHP's default limit of 8 MB for a request.
                const [button, input, zone, card, list, reload] = ['uploadButton', 'uploadInput', 'dropZone', 'uploads', 'uploadList', 'uploadsReload'].map(id => document.getElementById(id));
                const queue = [];
                let running = false, problems = false;

                const request = (method, params, options = {}) => fetch(`${url}?folder=${folder}&${new URLSearchParams(params)}`, { method, headers, ...options });

                // A short network outage shouldn't end a long upload.
                async function sendPiece(params, body, signal) {
                    for (let attempt = 1; ; attempt++) {
                        try {
                            return await request('POST', params, { body, signal, headers: { ...headers, 'Content-Type': 'application/octet-stream' } });
                        } catch (error) {
                            if (signal.aborted) throw new Error('Cancelled');
                            if (attempt === 4) throw new Error('No connection to Kellari');
                            await new Promise(resolve => setTimeout(resolve, attempt * 2000));
                        }
                    }
                }

                async function send({ file, row, abort }) {
                    const upload = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
                    let started = false;
                    try {
                        let offset = 0;
                        do {
                            if (abort.signal.aborted) throw new Error('Cancelled');
                            started = true;
                            const piece = file.slice(offset, offset + PIECE);
                            const response = await sendPiece({ file: file.name, upload, offset, size: file.size }, piece, abort.signal);
                            if (!response.ok) {
                                const answer = await response.json().catch(() => ({}));
                                throw new Error([401, 419].includes(response.status) ? 'You have been logged out. Reload the page.' : answer.message || `Error ${response.status}`);
                            }
                            offset += piece.size;
                            row.progress(file.size ? offset / file.size : 1);
                            if ((await response.json()).done) break;
                        } while (offset < file.size);
                        row.finish('Done', 'tone-ok');
                    } catch (error) {
                        problems = true;
                        row.finish(error.message, 'tone-bad');
                        if (started) request('DELETE', { upload }).catch(() => {});
                    }
                }

                function addRow(file, abort) {
                    const row = document.createElement('li');
                    row.className = 'upload';
                    row.innerHTML = '<span class="name"></span><div class="bar tone-cool"><i style="width:0"></i></div><span class="state num small">Waiting</span><button type="button" class="link small">Cancel</button>';
                    const [name, bar, state, cancel] = row.children;
                    name.textContent = file.name;
                    cancel.onclick = () => abort.abort();
                    list.append(row);
                    return {
                        progress(share) {
                            bar.firstChild.style.width = `${share * 100}%`;
                            state.textContent = `${Math.floor(share * 100)}%`;
                        },
                        finish(text, tone) {
                            state.textContent = text;
                            state.classList.add(tone);
                            bar.remove();
                            cancel.remove();
                        },
                    };
                }

                async function add(files) {
                    for (const file of files) {
                        const abort = new AbortController();
                        queue.push({ file, abort, row: addRow(file, abort) });
                    }
                    card.hidden = !list.children.length;
                    if (running || !queue.length) return;
                    running = true;
                    reload.hidden = true;
                    while (queue.length) await send(queue.shift());
                    running = false;
                    // Keep the messages on screen if something went wrong.
                    if (problems) reload.hidden = false; else location.reload();
                }

                const form = document.getElementById('changeForm');
                const change = (action, name = '') => {
                    form.action = action;
                    form.elements.name.value = name;
                    form.submit();
                };
                document.getElementById('newFolder').onclick = event => {
                    const name = prompt('Name of the new folder')?.trim();
                    if (name) change(event.target.dataset.action, name);
                };
                zone?.addEventListener('click', event => {
                    const { rename, delete: remove } = event.target.dataset;
                    if (!rename && !remove) return;
                    const old = event.target.parentElement.dataset.name;
                    if (remove) {
                        if (confirm(`Move ${old} to the trash?`)) change(remove);
                        return;
                    }
                    const name = prompt(`New name for ${old}`, old)?.trim();
                    if (name && name !== old) change(rename, name);
                });

                button.onclick = () => input.click();
                input.onchange = () => { add([...input.files]); input.value = ''; };

                addEventListener('dragover', event => { event.preventDefault(); zone.classList.add('dropping'); });
                addEventListener('dragleave', event => { if (!event.relatedTarget) zone.classList.remove('dropping'); });
                addEventListener('drop', event => {
                    event.preventDefault();
                    zone.classList.remove('dropping');
                    const items = [...event.dataTransfer.items].filter(item => item.kind === 'file');
                    const files = items.filter(item => !item.webkitGetAsEntry?.()?.isDirectory).map(item => item.getAsFile());
                    if (files.length < items.length) alert('Folders can\'t be uploaded, only files.');
                    add(files);
                });
                addEventListener('beforeunload', event => { if (running) event.preventDefault(); });
            })();
        </script>
    @endif
@endsection
