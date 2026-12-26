@extends('layouts.base')

@use('App\Support\Version')

@section('body')
    @php
        // Each link: route, icon, name, number of things, problems. The desktop
        // bar has the groups with a name in dropdowns; the mobile menu lists everything.
        $problems = fn (int $count, string $what) => $count ? "{$count} {$what}" : null;
        $menu = array_filter([
            ['name' => null, 'links' => [['dashboard', 'dashboard', 'Dashboard', null, null]]],
            ['name' => 'Storage', 'icon' => 'disk', 'links' => [
                ['storage.list', 'disk', 'Drives', null, $problems($storageProblemCount, 'with problems')],
                ['shares.list', 'share', 'Shares', $shareCount, $problems($shareProblemCount, 'not working')],
                ['files.show', 'file', 'Files', null, null],
                ['trash.list', 'trash', 'Trash', null, null],
            ]],
            ['name' => 'Smart Home', 'icon' => 'home', 'links' => array_filter([
                config('kellari.modules.sensors') ? ['sensors.list', 'sensor', 'Sensors', $sensorCount, $problems($sensorProblemCount, 'not answering')] : null,
                config('kellari.modules.cameras') ? ['cameras.list', 'camera', 'Cameras', $cameraCount, $problems($cameraProblemCount, 'not answering')] : null,
            ])],
            ['name' => null, 'links' => [['system.show', 'system', 'System', null, null], ['logs.list', 'log', 'Logs', null, null]]],
        ], fn (array $group) => $group['links'] !== []);
    @endphp
    @foreach ($menu as $i => $group)
        @push("links-{$i}")
            @foreach ($group['links'] as [$route, $icon, $name, $count, $problem])
                <a href="{{ route($route) }}" class="nav {{ request()->routeIs($route) ? 'on' : '' }}" @if (request()->routeIs($route)) aria-current="page" @endif>
                    <svg class="icon" aria-hidden="true"><use href="/icons.svg#{{ $icon }}"/></svg>{{ $name }}
                    @if ($count !== null)
                        <span class="dim num">{{ $count }}</span>
                    @endif
                    @if ($problem)
                        <span class="mark" title="{{ $problem }}">!</span>
                    @endif
                </a>
            @endforeach
        @endpush
    @endforeach

    <body class="app antialiased flex flex-col">
        <nav class="topbar">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 xl:px-8 h-16 flex items-center justify-between gap-6">
                <a href="{{ route('dashboard') }}" class="brand"><img src="{{ asset('favicon.svg') }}?v={{ filemtime(public_path('favicon.svg')) }}" alt=""><span>{{ config('app.name') }}</span></a>

                <div class="hidden xl:flex flex-1 items-center gap-1">
                    @foreach ($menu as $i => $group)
                        @if ($group['name'])
                            @php $failing = collect($group['links'])->filter(fn (array $link) => $link[4])->map(fn (array $link) => "{$link[2]}: {$link[4]}")->implode(', '); @endphp
                            <details class="group relative">
                                <summary class="nav {{ request()->routeIs(array_column($group['links'], 0)) ? 'on' : '' }}">
                                    <svg class="icon" aria-hidden="true"><use href="/icons.svg#{{ $group['icon'] }}"/></svg>{{ $group['name'] }}
                                    @if ($failing)
                                        <span class="mark" title="{{ $failing }}">!</span>
                                    @endif
                                    <svg class="icon turn" aria-hidden="true"><use href="/icons.svg#chevron"/></svg>
                                </summary>
                                <div class="menu card space-y-1">
                                    @stack("links-{$i}")
                                </div>
                            </details>
                        @else
                            @stack("links-{$i}")
                        @endif
                    @endforeach
                </div>

                <div class="hidden xl:flex items-center gap-4 text-sm">
                    <span class="dim">{{ Auth::user()->name }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn ghost">{{ __('Log Out') }}</button>
                    </form>
                </div>

                <details class="relative xl:hidden">
                    <summary class="btn ghost" aria-label="{{ __('Menu') }}"><svg class="icon" aria-hidden="true"><use href="/icons.svg#menu"/></svg></summary>
                    <div class="menu card space-y-1">
                        @foreach ($menu as $i => $group)
                            @stack("links-{$i}")
                        @endforeach
                        <div class="flex items-center justify-between gap-3 pt-2 pl-3 text-sm">
                            <span class="dim">{{ Auth::user()->name }}</span>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="btn ghost">{{ __('Log Out') }}</button>
                            </form>
                        </div>
                    </div>
                </details>
            </div>
        </nav>

        <main class="flex-1 w-full max-w-7xl mx-auto px-4 sm:px-6 xl:px-8 py-8 space-y-5">
            @if (session('success'))
                <div class="note tone-ok"><svg class="icon" aria-hidden="true"><use href="/icons.svg#check"/></svg><div>{{ session('success') }}</div></div>
            @endif

            @foreach (['default', 'apply'] as $bag)
                @if ($errors->getBag($bag)->any())
                    <div class="note tone-bad">
                        <svg class="icon" aria-hidden="true"><use href="/icons.svg#warning"/></svg>
                        <ul>
                            @foreach ($errors->getBag($bag)->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @endforeach

            @yield('content')
        </main>

        <footer class="dim small num text-center pb-6">{{ Version::label() }}</footer>

        <script nonce="{{ $nonce }}">
            // Close open menus with a click elsewhere or Escape.
            const closeMenus = (except) => document.querySelectorAll('.topbar details[open]').forEach((menu) => menu.contains(except) || (menu.open = false));
            document.addEventListener('click', (event) => closeMenus(event.target));
            document.addEventListener('keydown', (event) => event.key === 'Escape' && closeMenus(null));

            // What buttons and forms do. The browser refuses scripts in attributes, see SecurityHeaders.
            document.addEventListener('submit', (event) => event.target.dataset.confirm && ! confirm(event.target.dataset.confirm) && event.preventDefault());
            document.addEventListener('click', (event) => {
                const toggle = event.target.closest('[data-toggle]'), reveal = event.target.closest('[data-reveal]');
                if (toggle) document.getElementById(toggle.dataset.toggle).toggleAttribute('hidden');
                if (reveal) reveal.previousElementSibling.type = reveal.previousElementSibling.type === 'password' ? 'text' : 'password';
            });
            document.addEventListener('change', (event) => {
                if ('protocol' in event.target.dataset) event.target.form.querySelectorAll('[data-protocols]').forEach((el) => el.hidden = ! el.dataset.protocols.split(' ').includes(event.target.value));
            });

            // Fields that show only the rows of a table with all the typed words in their name.
            document.querySelectorAll('[data-filter]').forEach((field) => {
                const table = document.getElementById(field.dataset.filter);
                if (! table) return;
                const plain = (text) => text.normalize('NFC').toLowerCase();
                const rows = [...table.tBodies[0].querySelectorAll('.row:not([data-always])')].map((row) => [row, plain(row.querySelector('.file').textContent)]);
                const nothing = table.tBodies[0].insertRow();
                nothing.innerHTML = '<td colspan="9" class="dim text-center">Nothing with this name</td>';
                const filter = () => {
                    const words = plain(field.value).split(/\s+/).filter(Boolean);
                    let found = 0;
                    rows.forEach(([row, name]) => found += ! (row.hidden = ! words.every((word) => name.includes(word))));
                    nothing.hidden = found > 0 || ! words.length;
                    // The totals are those of everything.
                    if (table.tFoot) table.tFoot.hidden = words.length > 0;
                };
                field.addEventListener('input', filter);
                // The browser fills the field in again when coming back to the page.
                addEventListener('pageshow', filter);
            });

            // With a mouse, a group opens by pointing at it. Touch and keyboard click it.
            document.querySelectorAll('.group').forEach((group) => {
                let pointing = false;
                group.addEventListener('pointerenter', (event) => { if (event.pointerType === 'mouse') { closeMenus(group); pointing = group.open = true; } });
                group.addEventListener('pointerleave', (event) => { if (event.pointerType === 'mouse') pointing = group.open = false; });
                group.querySelector('summary').addEventListener('click', (event) => pointing && event.preventDefault());
            });
        </script>
    </body>
@endsection
