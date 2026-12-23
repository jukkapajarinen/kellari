<?php

namespace App\Services;

use App\Nas\Share;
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

    public function __construct(private ShareConfigWriter $writer, private SystemShares $system)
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

            $this->all = $this->sorted($managed->concat($this->system->read($managed)));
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
        return Cache::lock('kellari-shares', 120)->block(10, function () use ($change, $force) {
            $this->all = null;

            try {
                return $this->writer->apply($this->sorted($change($this->writer->read())), $force);
            } finally {
                $this->all = null;
            }
        });
    }

    private function sorted(Collection $shares): Collection
    {
        return $shares->sortBy(fn (Share $share) => mb_strtolower($share->name), SORT_NATURAL)->values();
    }
}
