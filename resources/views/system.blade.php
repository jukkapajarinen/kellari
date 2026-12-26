@extends('layouts.app')

@section('title', 'System')

@use('App\Nas\Share')
@use('App\Support\Bytes')
@use('Illuminate\Support\Carbon')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1>System</h1>
        <form method="POST" action="{{ route('system.refresh') }}">
            @csrf
            <button type="submit" class="btn" title="Read everything again and look for updates" @disabled($checking)>{{ __('Check Now') }}</button>
        </form>
    </div>

    <section class="card">
        <div class="card-head"><h2>Machine</h2></div>
        <table class="tbl info">
            <tbody>
                @foreach ($facts as $label => $value)
                    <tr class="row"><th scope="row">{{ $label }}</th><td>{{ $value }}</td></tr>
                @endforeach
                @if ($temperature !== null)
                    <tr class="row"><th scope="row">Temperature</th><td class="{{ $temperature >= 85 ? 'tone-bad' : ($temperature >= 75 ? 'tone-warn' : '') }}">{{ number_format($temperature, 0) }} °C</td></tr>
                @endif
                @if ($fans)
                    <tr class="row"><th scope="row">{{ Str::plural('Fan', count($fans)) }}</th><td>{{ collect($fans)->map(fn ($speed) => $speed ? "{$speed} rpm" : 'Off')->join(', ') }}</td></tr>
                @endif
                <tr class="row">
                    <th scope="row">Updates</th>
                    <td>
                        @if ($checking)
                            <span class="dim">Checking…</span>
                        @elseif ($updates === null)
                            <span class="dim">Not checked</span>
                        @elseif ($updates === [])
                            <span class="tone-ok">System up to date</span>
                        @else
                            <a href="{{ route('dashboard') }}" class="tone-warn hover:underline">{{ count($updates) }} {{ Str::plural('update', count($updates)) }} available</a>
                        @endif
                    </td>
                </tr>
            </tbody>
        </table>
    </section>

    <section class="card">
        <div class="card-head"><h2>Load</h2></div>
        @foreach (['load' => 'Processor', 'memory' => 'Memory', 'swap' => 'Swap'] as $key => $label)
            @continue ($usage[$key] === null)
            @php
                $use = $usage[$key];
                $tone = $use['percent'] >= 90 ? 'tone-bad' : ($use['percent'] >= 75 ? 'tone-warn' : 'tone-ok');
            @endphp
            <div class="space">
                <div class="where font-semibold">{{ $label }}</div>
                <div class="bar {{ $tone }}" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round(min(100, $use['percent'])) }}" aria-label="{{ $label }} in use">
                    <i style="width: {{ min(100, $use['percent']) }}%"></i>
                </div>
                <div class="free">
                    @if ($key === 'load')
                        <div title="Average of 1, 5 and 15 minutes. More than the number of cores means work is waiting."><span class="font-semibold">{{ $use['averages'] }}</span></div>
                        <div class="dim small">load, {{ $use['cores'] }} {{ Str::plural('core', $use['cores']) }}</div>
                    @else
                        <div><span class="font-semibold">{{ Bytes::format($use['free']) }}</span> free</div>
                        <div class="dim small">{{ number_format($use['percent'], 0) }}% of {{ Bytes::format($use['total']) }} used</div>
                    @endif
                </div>
            </div>
        @endforeach
    </section>

    @if ($arrays)
        <section class="card scroll">
            <div class="card-head"><h2>RAID</h2></div>
            <table class="tbl">
                <thead><tr><th>Name</th><th>Level</th><th>Partitions</th><th class="r">State</th></tr></thead>
                <tbody>
                    @foreach ($arrays as $array)
                        <tr class="row">
                            <td class="font-semibold">{{ $array['name'] }}</td>
                            <td>{{ $array['level'] }}</td>
                            <td>{{ $array['drives'] }}</td>
                            <td class="r"><span class="pill tone-{{ $array['tone'] }}">{{ $array['state'] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif

    <section class="card scroll">
        <div class="card-head"><h2>Services</h2></div>
        <table class="tbl">
            <tbody>
                @forelse ($services as $service)
                    <tr class="row">
                        <td class="font-semibold">{{ $service['name'] }}</td>
                        <td class="dim">{{ $service['unit'] }}</td>
                        <td class="r"><span class="pill {{ $service['tone'] === 'dim' ? 'dim' : "tone-{$service['tone']}" }}">{{ $service['state'] }}</span></td>
                    </tr>
                @empty
                    <tr><td class="dim text-center">Services can't be read here</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <section class="card scroll">
        <div class="card-head">
            <h2>Connections</h2>
            @if ($connections)
                <span class="dim small">{{ $connections->where('now', true)->count() }} now</span>
            @endif
        </div>
        <table class="tbl">
            @if ($connections?->isNotEmpty())
                <thead><tr><th>User</th><th>Address</th><th>Over</th><th>Since</th><th class="r">Last seen</th></tr></thead>
            @endif
            <tbody>
                @forelse ($connections?->take(20) ?? [] as $visit)
                    @php $time = fn (int $at) => Carbon::createFromTimestamp($at, config('app.timezone'))->format('d.m.Y H:i'); @endphp
                    <tr class="row">
                        <td class="font-semibold">
                            @if ($visit['user'] === '')
                                <span class="dim font-normal" title="{{ Share::PROTOCOLS[$visit['protocol']] }} has no users">–</span>
                            @else
                                {{ $visit['user'] === 'nobody' ? 'Guest' : $visit['user'] }}
                            @endif
                        </td>
                        <td>{{ $visit['address'] }}</td>
                        <td>{{ Share::PROTOCOLS[$visit['protocol']] }}</td>
                        <td class="num dim whitespace-nowrap">{{ $time($visit['from']) }}</td>
                        <td class="r num dim whitespace-nowrap">
                            @if ($visit['now'])
                                <span class="pill tone-ok">Connected</span>
                            @else
                                {{ $time($visit['to']) }}
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="dim text-center">{{ $connections === null ? "Connections can't be read. Install deploy/kellari-connections and deploy/sudoers, see README.md." : 'Nobody has connected yet' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <section class="card scroll">
        <div class="card-head"><h2>Users</h2></div>
        <table class="tbl">
            <thead><tr><th>Name</th><th>Groups</th><th>Home</th><th>Shell login</th><th>Kellari login</th></tr></thead>
            <tbody>
                @forelse ($users as $user)
                    <tr class="row">
                        <td>
                            <span class="font-semibold">{{ $user['name'] }}</span>
                            @if ($user['full_name'] !== '' && $user['full_name'] !== $user['name'])
                                <span class="dim small ml-1">{{ $user['full_name'] }}</span>
                            @endif
                            @if ($user['files'])
                                <span class="pill dim" title="Kellari runs as this user and stores the files in shares as it">Files</span>
                            @endif
                        </td>
                        <td>{{ $user['groups'] }}</td>
                        <td>{{ $user['home'] }}</td>
                        <td class="{{ $user['shell'] ? '' : 'dim' }}">{{ $user['shell'] ? 'Yes' : 'No' }}</td>
                        <td class="{{ $user['kellari'] ? 'tone-ok' : 'dim' }}">{{ $user['kellari'] ? 'Yes' : 'No' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="dim text-center">No users</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    @if ($checking)
        <script nonce="{{ $nonce }}">
            // Show the result when it's there, but never cancel a click on another page.
            const reload = setTimeout(() => location.reload(), 15000);
            addEventListener('beforeunload', () => clearTimeout(reload));
        </script>
    @endif
@endsection
