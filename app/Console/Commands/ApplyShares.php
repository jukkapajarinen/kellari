<?php

namespace App\Console\Commands;

use App\Nas\Share;
use App\Services\ActionLog;
use App\Services\ShareAccess;
use App\Services\Shares;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class ApplyShares extends Command
{
    protected $signature = 'kellari:apply-shares';

    protected $description = 'Rewrite the Samba, NFS and DLNA files with Kellari\'s shares, reload the services and set the permissions of the shared folders';

    public function handle(Shares $shares, ShareAccess $access): int
    {
        $problems = array_values(array_filter([
            ...$shares->managed()->map(fn (Share $share) => $access->grant($share)),
            ...$shares->change(fn (Collection $managed) => $managed, force: true),
        ]));

        ActionLog::record('Re-applied the share configuration'.($problems ? ': not everything could be applied' : ''), failed: (bool) $problems);

        foreach ($problems as $problem) {
            $this->error($problem);
        }

        if (! $problems) {
            $this->info('Wrote '.implode(', ', [config('kellari.samba.config_path'), config('kellari.nfs.exports_path'), config('kellari.dlna.config_path'), config('kellari.sftp.config_path')]).'.');
        }

        return $problems ? self::FAILURE : self::SUCCESS;
    }
}
