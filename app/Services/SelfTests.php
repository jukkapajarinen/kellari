<?php

namespace App\Services;

use App\Nas\Disk;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Has drives test themselves. They do that on their own, in the background and
 * without changing anything; the result is in their SMART data afterwards.
 */
class SelfTests
{
    /**
     * smartctl's name for each kind => what it is called here.
     */
    public const KINDS = ['short' => 'Short', 'long' => 'Full'];

    public function __construct(private StorageInspector $storage)
    {
    }

    /**
     * @param  string  $kind  key of KINDS
     *
     * @throws RuntimeException when the drive doesn't start the test
     */
    public function start(Disk $disk, string $kind): void
    {
        $result = Process::timeout(30)->run([...config('kellari.smartctl'), '--json=c', "--test={$kind}", $disk->path]);

        // The other bits of the exit code are about the drive's health.
        if ($result->exitCode() & 0b111) {
            $message = json_decode($result->output(), true)['smartctl']['messages'][0]['string'] ?? trim($result->errorOutput());

            throw new RuntimeException($message ?: "smartctl exit code {$result->exitCode()}");
        }

        $this->storage->forget($disk);
        Cache::put($this->key($disk, $kind), true, now()->addDays(max(1, config("kellari.smart_tests.{$kind}"))));
    }

    /**
     * Start the next scheduled test that is due, one drive at a time so the
     * others stay fast.
     */
    public function startDue(): void
    {
        $kinds = array_filter(['long', 'short'], fn (string $kind) => config("kellari.smart_tests.{$kind}") > 0);

        // Reading the drives is slow on a small machine, so not every minute.
        if (! $kinds || ! Cache::add('smart-tests-checked', true, now()->addMinutes(30))) {
            return;
        }

        $disks = $this->storage->disks();

        if ($disks->contains(fn (Disk $disk) => $disk->testing !== null)) {
            return;
        }

        foreach ($disks->where('can_test', true) as $disk) {
            foreach ($kinds as $kind) {
                if (Cache::has($this->key($disk, $kind))) {
                    continue;
                }

                try {
                    $this->start($disk, $kind);
                    ActionLog::record('Started the scheduled '.mb_strtolower(self::KINDS[$kind]).' test of '.basename($disk->path));

                    return;
                } catch (RuntimeException $e) {
                    Log::warning("Storage: no {$kind} test of {$disk->path}: {$e->getMessage()}");
                    // Tomorrow is soon enough to try again.
                    Cache::put($this->key($disk, $kind), true, now()->addDay());
                }
            }
        }
    }

    private function key(Disk $disk, string $kind): string
    {
        return "smart-tested:{$kind}:".md5($disk->serial ?? $disk->path);
    }
}
