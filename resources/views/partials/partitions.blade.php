{{-- What is on $disk: partitions, and inside them unlocked encryption, LVM and RAID. --}}
@use('App\Support\Bytes')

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
                                <x-pill tone="warn" icon="lock">Locked</x-pill>
                            @elseif ($partition['encryption'] === 'unlocked')
                                <x-pill tone="ok" icon="unlock">Unlocked</x-pill>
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
