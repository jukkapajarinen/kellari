<?php

namespace App\Console\Commands;

use App\Models\Share;
use App\Services\ShareAccess;
use App\Services\ShareConfigWriter;
use Illuminate\Console\Command;

class ApplyShares extends Command
{
    protected $signature = 'kellari:apply-shares';

    protected $description = 'Regenerate the Samba, NFS and DLNA share files from the database, reload the daemons and set the permissions of the shared folders';

    public function handle(ShareConfigWriter $writer, ShareAccess $access): int
    {
        $problems = array_values(array_filter([
            ...Share::orderBy('name')->get()->map(fn (Share $share) => $access->grant($share)),
            ...$writer->apply(force: true),
        ]));

        foreach ($problems as $problem) {
            $this->error($problem);
        }

        if (! $problems) {
            $this->info('Wrote '.implode(', ', [config('kellari.samba.config_path'), config('kellari.nfs.exports_path'), config('kellari.dlna.config_path')]).'.');
        }

        return $problems ? self::FAILURE : self::SUCCESS;
    }
}
