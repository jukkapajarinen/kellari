<?php

namespace App\Console\Commands;

use App\Nas\Disk;
use App\Nas\Volume;
use App\Services\StorageInspector;
use Illuminate\Console\Command;

class CheckStorageCommand extends Command
{
    protected $signature = 'kellari:check-storage';

    protected $description = 'Read disks, SMART data and mounted filesystems now, and print what was found';

    public function handle(StorageInspector $storage): int
    {
        $storage->refresh();

        $this->table(['Disk', 'Size', 'SMART', 'Temp', 'Bad sectors', 'Status'], $storage->disks()->map(fn (Disk $disk) => [
            $disk->name,
            round($disk->size_bytes / 1e9).' GB',
            $disk->smart_available ? 'yes' : 'no',
            $disk->temperature !== null ? "{$disk->temperature} °C" : '-',
            $disk->bad_sectors ?? '-',
            $disk->status,
        ]));

        $this->table(['Mount point', 'Source', 'Type', 'Used'], $storage->volumes()->map(fn (Volume $volume) => [
            $volume->mount_point,
            $volume->source,
            $volume->fstype,
            $volume->present ? "{$volume->used_percent}%" : 'not mounted',
        ]));

        return self::SUCCESS;
    }
}
