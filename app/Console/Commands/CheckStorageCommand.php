<?php

namespace App\Console\Commands;

use App\Jobs\CheckStorage;
use App\Models\Disk;
use App\Models\Volume;
use Illuminate\Console\Command;

class CheckStorageCommand extends Command
{
    protected $signature = 'kellari:check-storage';

    protected $description = 'Read disks, SMART data and mounted filesystems now, and print what was found';

    public function handle(): int
    {
        CheckStorage::dispatchSync();

        $this->table(['Disk', 'Size', 'SMART', 'Temp', 'Bad sectors', 'Status'], Disk::orderBy('path')->get()->map(fn (Disk $disk) => [
            $disk->name,
            round($disk->size_bytes / 1e9).' GB',
            $disk->smart_available ? 'yes' : 'no',
            $disk->temperature !== null ? "{$disk->temperature} °C" : '-',
            $disk->bad_sectors ?? '-',
            $disk->status,
        ]));

        $this->table(['Mount point', 'Source', 'Type', 'Used'], Volume::where('present', true)->orderBy('mount_point')->get()->map(fn (Volume $volume) => [
            $volume->mount_point,
            $volume->source,
            $volume->fstype,
            "{$volume->used_percent}%",
        ]));

        return self::SUCCESS;
    }
}
