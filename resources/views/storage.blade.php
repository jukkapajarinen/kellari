@extends('layouts.app')

@section('title', 'Storage')

@use('App\Services\SelfTests')
@use('App\Support\Bytes')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1>Storage</h1>
        <form method="POST" action="{{ route('storage.refresh') }}">
            @csrf
            <button type="submit" class="btn" title="Read the SMART data again and start a short self-test on every drive">{{ __('Check Now') }}</button>
        </form>
    </div>

    @if ($disks->isNotEmpty() && $disks->where('smart_available', true)->isEmpty())
        <div class="note tone-warn">
            <svg class="icon" aria-hidden="true"><use href="/icons.svg#warning"/></svg>
            <div>
                @if (file_exists('/.dockerenv'))
                    No SMART data: the container can't see the drives. Start it with <span class="mono">docker compose -f compose.yaml -f compose.smart.yaml up -d app</span>
                @else
                    No SMART data. Check that <span class="mono">smartmontools</span> and <span class="mono">deploy/sudoers</span> are installed.
                @endif
            </div>
        </div>
    @endif

    @if (($worn = $disks->where('bad_sectors', '>', 0)->merge($disks->where('status', 'failing'))->unique('path'))->isNotEmpty())
        <div class="note tone-bad">
            <svg class="icon" aria-hidden="true"><use href="/icons.svg#warning"/></svg>
            <div>{{ $worn->map(fn ($disk) => basename($disk->path))->join(', ', ' and ') }} {{ $worn->count() === 1 ? 'is' : 'are' }} wearing out. Keep a backup somewhere else and plan a replacement.</div>
        </div>
    @endif

    @foreach ($disks->where('test_failed', true) as $disk)
        <div class="note tone-bad">
            <svg class="icon" aria-hidden="true"><use href="/icons.svg#warning"/></svg>
            <div>{{ basename($disk->path) }} failed its last self-test: {{ $disk->smart['self_test']['status'] }}. Keep a backup somewhere else and plan a replacement.</div>
        </div>
    @endforeach

    @foreach ($arrays as $array)
        <div class="note tone-{{ $array['tone'] }}">
            <svg class="icon" aria-hidden="true"><use href="/icons.svg#warning"/></svg>
            <div>{{ trim("{$array['level']} {$array['name']}") }}: {{ $array['state'] }}. <a href="{{ route('system.show') }}" class="link">Details</a></div>
        </div>
    @endforeach

    <section class="card">
        <div class="card-head"><h2>Space</h2></div>
        @forelse ($volumes->sortByDesc('size_bytes') as $volume)
            @php $on = $disks->filter(fn ($disk) => isset($disk->uses[$volume->mount_point]) && ! str_starts_with($disk->uses[$volume->mount_point], 'Spare')); @endphp
            <div class="space" title="{{ $volume->source }}, {{ $volume->fstype }}">
                <div class="where">
                    <div class="font-semibold">{{ $volume->mount_point === '/' ? 'System' : $volume->mount_point }}
                        @if ($volume->nearly_full)
                            <span class="mark" title="Nearly full">!</span>
                        @endif
                    </div>
                    @if ($on->isNotEmpty())
                        <div class="dim small">on {{ $on->map(fn ($disk) => basename($disk->path))->join(', ') }}</div>
                    @endif
                </div>
                @if ($volume->present)
                    @php $tone = $volume->nearly_full ? 'tone-bad' : ($volume->used_percent >= 75 ? 'tone-warn' : 'tone-ok'); @endphp
                    <div class="bar {{ $tone }}" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $volume->used_percent }}" aria-label="Used space on {{ $volume->mount_point }}">
                        <i style="width: {{ min(100, $volume->used_percent) }}%"></i>
                    </div>
                    <div class="free">
                        <div><span class="font-semibold">{{ Bytes::format($volume->available_bytes) }}</span> free</div>
                        <div class="dim small">{{ number_format($volume->used_percent, 0) }}% of {{ Bytes::format($volume->size_bytes) }} used</div>
                    </div>
                @else
                    <div class="tone-bad flex-1">Not mounted <span class="mark" title="Drive missing or not mounted">!</span></div>
                @endif
            </div>
        @empty
            <div class="space dim">Nothing mounted</div>
        @endforelse
    </section>

    <section class="card drives">
        <div class="card-head"><h2>Drives</h2><span class="dim small">Click a drive for details</span></div>
        <div class="line head dim">
            <span></span><span>Drive</span><span>Used for</span><span>Temp</span><span>Age</span><span>Bad sectors</span><span>Health</span>
        </div>
        @forelse ($disks as $disk)
            <details>
                <summary class="line">
                    <svg class="icon turn" aria-hidden="true"><use href="/icons.svg#chevron"/></svg>
                    <div class="name">
                        <div class="font-semibold">{{ basename($disk->path) }} <span class="dim font-normal">{{ Bytes::format($disk->size_bytes, 0) }} {{ $disk->rotational ? 'HDD' : 'SSD' }}</span></div>
                        <div class="dim small truncate">{{ $disk->model ?? 'Unknown model' }}</div>
                    </div>
                    <div class="uses">
                        @forelse ($disk->uses as $use)
                            <div>{{ $use }}</div>
                        @empty
                            <div class="dim">Not in use</div>
                        @endforelse
                    </div>
                    <span data-label="Temp" class="{{ $disk->temperature >= 50 ? 'tone-bad' : '' }}">{{ $disk->temperature !== null ? number_format($disk->temperature, 0).' °C' : '–' }}</span>
                    <span data-label="Age" @if ($disk->power_on_hours !== null) title="{{ number_format($disk->power_on_hours) }} hours" @endif>{{ $disk->power_on_hours !== null ? number_format($disk->power_on_hours / 24 / 365, 1).' years' : '–' }}</span>
                    <span data-label="Bad sectors" class="{{ $disk->bad_sectors > 0 ? 'tone-bad font-semibold' : '' }}">{{ $disk->bad_sectors ?? '–' }}</span>
                    <span class="health">
                        <span class="pill {{ $disk->tone }}">{{ $disk->health }}</span>
                        @if ($disk->testing !== null)
                            <span class="block dim small">Testing, {{ $disk->testing }}%</span>
                        @endif
                    </span>
                </summary>
                <div class="inside">
                    {{-- What is on $disk: partitions, and inside them unlocked encryption, LVM and RAID. --}}

                    @php $contents = ['crypto_LUKS' => 'LUKS', 'LVM2_member' => 'LVM', 'linux_raid_member' => 'RAID member', 'zfs_member' => 'ZFS member']; @endphp

                    @if ($disk->partitions)
                        <div class="scroll">
                            <table class="tbl slim">
                                <thead>
                                    <tr><th class="w-1/3">Partition</th><th class="w-1/4">Contents</th><th>Mounted at</th><th class="r">Size</th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($disk->partitions as $partition)
                                        <tr class="row">
                                            <td>
                                                <div style="padding-left: {{ $partition['depth'] * 1.5 }}rem">
                                                    <span class="mono">{{ $partition['depth'] ? '└ ' : '' }}{{ $partition['name'] }}</span>
                                                    @if ($partition['label'])
                                                        <span class="dim small ml-1">{{ $partition['label'] }}</span>
                                                    @endif
                                                </div>
                                            </td>
                                            <td class="whitespace-nowrap">
                                                {{ $contents[$partition['fstype']] ?? $partition['fstype'] ?? 'Unknown' }}
                                                @if ($partition['encryption'] === 'locked')
                                                    <span class="pill tone-warn"><svg class="icon" aria-hidden="true"><use href="/icons.svg#lock"/></svg>Locked</span>
                                                @elseif ($partition['encryption'] === 'unlocked')
                                                    <span class="pill tone-ok"><svg class="icon" aria-hidden="true"><use href="/icons.svg#unlock"/></svg>Unlocked</span>
                                                @endif
                                            </td>
                                            <td class="mono">{{ implode(', ', $partition['mounts']) }}</td>
                                            <td class="r num whitespace-nowrap">{{ Bytes::format($partition['size_bytes']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    {{-- Everything SMART reported for $disk, folded away below its key figures. --}}

                    @php
                        $smart = $disk->smart;
                        $test = $smart['self_test'] ?? null;
                        $count = fn (?int $value) => $value === null ? null : number_format($value);
                        $percent = fn (?int $value) => $value === null ? null : "{$value}%";

                        // Label => [value, whether it is a bad sign]. Only what the drive reports is shown.
                        $facts = array_filter([
                            'Serial' => [$disk->serial, false],
                            'Wear used' => [$percent($smart['wear_percent'] ?? null), ($smart['wear_percent'] ?? 0) >= 90],
                            'Spare left' => [$percent($smart['spare_percent'] ?? null), ($smart['spare_percent'] ?? 100) <= ($smart['spare_threshold'] ?? 0)],
                            'Data written' => [isset($smart['written_bytes']) ? Bytes::format($smart['written_bytes']) : null, false],
                            'Data read' => [isset($smart['read_bytes']) ? Bytes::format($smart['read_bytes']) : null, false],
                            'Power cycles' => [$count($smart['power_cycles'] ?? null), false],
                            'Unsafe shutdowns' => [$count($smart['unsafe_shutdowns'] ?? null), false],
                            'Logged errors' => [$count($smart['error_count'] ?? null), false],
                            'Firmware' => [$smart['firmware'] ?? null, false],
                        ], fn (array $fact) => $fact[0] !== null);
                    @endphp

                    @if ($disk->can_test)
                        <div class="card-foot flex flex-wrap items-center gap-3 small">
                            <span class="dim">Self-test</span>
                            @if ($disk->testing !== null)
                                <span class="tone-cool">Going on, {{ $disk->testing }}% done</span>
                            @else
                                @foreach (SelfTests::KINDS as $kind => $name)
                                    <form method="POST" action="{{ route('storage.test') }}">
                                        @csrf
                                        <input type="hidden" name="disk" value="{{ $disk->path }}">
                                        <button type="submit" name="kind" value="{{ $kind }}" class="link" title="{{ $kind === 'short' ? 'Takes a few minutes' : 'Reads the whole drive, '.($smart['test_minutes'] ? 'takes about '.max(1, round($smart['test_minutes'] / 60)).' h' : 'can take hours') }}">{{ $name }}</button>
                                    </form>
                                @endforeach
                            @endif
                            @if ($test)
                                <span class="{{ $disk->test_failed ? 'tone-bad' : 'dim' }}">Last: {{ $test['status'] }}</span>
                            @endif
                        </div>
                    @endif

                    @if ($smart)
                        <details class="smart">
                            <summary><svg class="icon" aria-hidden="true"><use href="/icons.svg#chevron"/></svg>SMART</summary>
                            <dl class="card-body facts num">
                                @foreach ($facts as $label => [$value, $bad])
                                    <div><dt>{{ $label }}</dt><dd class="{{ $bad ? 'tone-bad' : '' }}">{{ $value }}</dd></div>
                                @endforeach
                                <div>
                                    <dt>Last self-test</dt>
                                    <dd class="{{ ($test['passed'] ?? null) === false ? 'tone-bad' : '' }}">{{ $test['status'] ?? 'None' }}</dd>
                                    @if ($test)
                                        <dd class="dim">{{ implode(', ', array_filter([$test['type'], $test['hours'] !== null ? 'at '.number_format($test['hours']).' h' : null])) }}</dd>
                                    @endif
                                </div>
                            </dl>
                            @if ($smart['attributes'])
                                <div class="scroll">
                                    <table class="tbl slim">
                                        <thead>
                                            <tr><th class="r">ID</th><th>Attribute</th><th class="r">Value</th><th class="r">Worst</th><th class="r">Threshold</th><th class="r">Raw</th><th>Status</th></tr>
                                        </thead>
                                        <tbody class="num">
                                            @foreach ($smart['attributes'] as $attribute)
                                                <tr class="row">
                                                    <td class="r dim">{{ $attribute['id'] }}</td>
                                                    <td>{{ str_replace('_', ' ', $attribute['name']) }}</td>
                                                    <td class="r">{{ $attribute['value'] ?? '–' }}</td>
                                                    <td class="r dim">{{ $attribute['worst'] ?? '–' }}</td>
                                                    <td class="r dim">{{ $attribute['threshold'] ?? '–' }}</td>
                                                    <td class="r mono">{{ $attribute['raw'] }}</td>
                                                    <td>
                                                        @switch ($attribute['status'])
                                                            @case('failing') <span class="pill tone-bad">Failing</span> @break
                                                            @case('failed_before') <span class="pill tone-warn">Failed before</span> @break
                                                            @case('warning') <span class="pill tone-warn">Warning</span> @break
                                                            @default <span class="dim">OK</span>
                                                        @endswitch
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </details>
                    @endif
                </div>
            </details>
        @empty
            <div class="p-8 text-center dim">No drives</div>
        @endforelse
    </section>
@endsection
