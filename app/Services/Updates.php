<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

/**
 * Finds out which packages apt can update. That can take a minute on a small
 * machine, so the scheduler does it and pages show what it found.
 *
 * Nothing is installed or downloaded: apt itself refreshes its package lists
 * every day (APT::Periodic::Update-Package-Lists).
 */
class Updates
{
    private const KEY = 'updates';

    /**
     * There while a check is going on.
     */
    private const CHECKING = 'updates-checking';

    private const TIMEOUT = 900;

    /**
     * Files that change when packages are installed or the lists refreshed.
     */
    private const STATE = ['/var/lib/dpkg/status', '/var/lib/apt/lists'];

    /**
     * Null when it isn't known: not checked yet, or the last check failed.
     *
     * @return array<int, array{name: string, from: string, to: string, security: bool}>|null
     */
    public function available(): ?array
    {
        return Cache::get(self::KEY)['packages'] ?? null;
    }

    public function outdated(): bool
    {
        $checked = Cache::get(self::KEY)['checked_at'] ?? 0;
        clearstatcache();

        return $checked < time() - 86400
            || collect(self::STATE)->contains(fn (string $path) => (int) @filemtime($path) > $checked);
    }

    public function checking(): bool
    {
        return Cache::has(self::CHECKING);
    }

    public function check(): void
    {
        if ($this->begin()) {
            $this->run();
        }
    }

    /**
     * Check once the page has been sent, so nobody has to wait for it.
     */
    public function checkInBackground(): void
    {
        if ($this->begin()) {
            app()->terminating(function () {
                ignore_user_abort(true);
                set_time_limit(0);
                $this->run();
            });
        }
    }

    /**
     * One check at a time. The mark expires by itself in case a check gets killed.
     */
    private function begin(): bool
    {
        return Cache::add(self::CHECKING, true, self::TIMEOUT + 60);
    }

    private function run(): void
    {
        try {
            $this->ask();
        } finally {
            Cache::forget(self::CHECKING);
        }
    }

    private function ask(): void
    {
        // Packages that change during the check make it outdated again.
        $started = time();
        $result = Process::timeout(self::TIMEOUT)->env(['LC_ALL' => 'C'])->run(['nice', 'apt-get', '--simulate', '--quiet', '--with-new-pkgs', 'upgrade']);

        if (! $result->successful()) {
            Log::warning('Updates: apt-get failed: '.trim($result->errorOutput()));
            Cache::forever(self::KEY, ['checked_at' => $started, 'packages' => null]);

            return;
        }

        // "Inst nginx [1.18.0-6] (1.18.0-7 Debian-Security:11/oldstable [armel])".
        // New packages have no version in brackets and aren't updates.
        preg_match_all('/^Inst (\S+) \[([^\]]+)\] \((\S+) ([^)]*)\)/m', $result->output(), $matches, PREG_SET_ORDER);

        Cache::forever(self::KEY, ['checked_at' => $started, 'packages' => array_map(fn (array $match) => [
            'name' => $match[1],
            'from' => $match[2],
            'to' => $match[3],
            'security' => stripos($match[4], 'security') !== false,
        ], $matches)]);
    }
}
