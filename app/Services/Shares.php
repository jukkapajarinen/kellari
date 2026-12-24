<?php

namespace App\Services;

use App\Nas\Share;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * All shares of this machine. There is no list of them anywhere else: Kellari's
 * own are read back from the files ShareConfigWriter writes, the others from
 * the configuration of Samba, NFS and minidlna.
 */
class Shares
{
    /**
     * @var Collection<int, Share>|null
     */
    private ?Collection $all = null;

    public function __construct(private ShareConfigWriter $writer, private SystemShares $system, private ShareStatus $status)
    {
    }

    /**
     * @return Collection<int, Share>
     */
    public function all(): Collection
    {
        if ($this->all === null) {
            try {
                $managed = $this->writer->read();
            } catch (RuntimeException $e) {
                // Changing shares fails with the same message, so nothing gets lost.
                Log::error("Share config: {$e->getMessage()}");
                $managed = collect();
            }

            $this->all = $this->sorted($managed->concat($this->system->read($managed)))
                ->each(fn (Share $share) => $share->problem = $this->status->problem($share));
        }

        return $this->all;
    }

    /**
     * The shares made in Kellari, the only ones it changes.
     *
     * @return Collection<int, Share>
     */
    public function managed(): Collection
    {
        return $this->all()->where('managed', true)->values();
    }

    /**
     * Change Kellari's shares and write them to the configuration files.
     *
     * @param  callable(Collection<int, Share>): Collection<int, Share>  $change
     * @return array<int, string> problems with reloading the services
     *
     * @throws RuntimeException when the files can't be read or written
     */
    public function change(callable $change, bool $force = false): array
    {
        // Two changes at the same time would otherwise undo one another.
        try {
            return Cache::lock('kellari-shares', 120)->block(10, function () use ($change, $force) {
                try {
                    return $this->writer->apply($this->sorted($change($this->writer->read())), $force);
                } finally {
                    $this->all = null;
                    $this->status->refresh();
                }
            });
        } catch (LockTimeoutException) {
            throw new RuntimeException('Another change is still being saved. Try again in a moment.');
        }
    }

    private function sorted(Collection $shares): Collection
    {
        return $shares->sortBy(fn (Share $share) => mb_strtolower($share->name), SORT_NATURAL)->values();
    }
}
