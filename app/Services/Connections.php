<?php

namespace App\Services;

use App\Nas\Share;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

/**
 * Who is connected to the file servers, and who was. The servers only know the
 * first, so the scheduler looks every time it runs and the visits are kept in a
 * file. Somebody who comes and goes in between is missed, except over SFTP,
 * where every login is in the system's log.
 */
class Connections
{
    private const KEEP = 100;

    /**
     * Devices drop idle connections and make new ones all the time. Within this
     * many seconds, that is still the same visit.
     */
    private const GAP = 1800;

    /**
     * Pages don't look again if it has been fewer seconds than this.
     */
    private const FRESH = 20;

    /**
     * Visits, those connected now first and then the latest. Null when they can't be read.
     *
     * @return Collection<int, array{protocol: string, user: string, address: string, from: int, to: int, now: bool}>|null
     */
    public function all(): ?Collection
    {
        $this->look(self::FRESH);
        clearstatcache();
        $visits = $this->read(@file_get_contents($this->path()));

        // An old list would show people who have left long ago as connected.
        return $visits === null || time() - (int) @filemtime($this->path()) > self::FRESH + 60
            ? null
            : collect($visits)->sortBy([['now', 'desc'], ['to', 'desc']])->values();
    }

    /**
     * Ask the servers and note down who is there.
     *
     * @param  int  $fresh  do nothing if that was done in the last so many seconds
     */
    public function look(int $fresh = 0): void
    {
        $file = @fopen($this->path(), 'c+b');

        // Somebody else is looking already.
        if (! $file || ! flock($file, LOCK_EX | LOCK_NB)) {
            return;
        }

        $old = fstat($file);

        if ($fresh && $old['size'] > 0 && time() - $old['mtime'] < $fresh) {
            return;
        }

        $result = Process::timeout(20)->run(explode(' ', config('kellari.connections_command')));

        if (! $result->successful()) {
            Log::info('Connections: '.trim($result->errorOutput()));

            return;
        }

        $visits = $this->merge($this->read(stream_get_contents($file)) ?? [], $result->output(), time());
        rewind($file);
        ftruncate($file, 0);
        fwrite($file, json_encode($visits, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        fclose($file);
    }

    /**
     * @param  array<int, array<string, mixed>>  $visits
     * @param  string  $output  of deploy/kellari-connections
     * @return array<int, array<string, mixed>>
     */
    private function merge(array $visits, string $output, int $time): array
    {
        $visits = array_map(fn (array $visit) => ['now' => false] + $visit, $visits);

        // Logins before those who are there now, so that a visit starts with its login.
        $seen = collect(explode("\n", $output))
            ->map(fn (string $line) => explode("\t", $line))
            ->filter(fn (array $fields) => count($fields) === 4 && isset(Share::PROTOCOLS[$fields[1]]))
            ->unique()
            ->sortBy(fn (array $fields) => $fields[0] === 'now' ? INF : (int) $fields[0]);

        foreach ($seen as [$when, $protocol, $user, $address]) {
            $at = $when === 'now' ? $time : (int) $when;
            $key = null;

            foreach ($visits as $i => $visit) {
                if ([$visit['protocol'], $visit['user'], $visit['address']] === [$protocol, $user, $address]
                    && $at >= $visit['from'] - self::GAP && $at <= $visit['to'] + self::GAP) {
                    $key = $i;
                }
            }

            if ($key === null) {
                $visits[] = ['protocol' => $protocol, 'user' => $user, 'address' => $address, 'from' => $at, 'to' => $at, 'now' => $when === 'now'];

                continue;
            }

            $visits[$key]['from'] = min($visits[$key]['from'], $at);
            $visits[$key]['to'] = max($visits[$key]['to'], $at);
            $visits[$key]['now'] = $visits[$key]['now'] || $when === 'now';
        }

        return collect($visits)->sortByDesc('to')->take(self::KEEP)->values()->all();
    }

    /**
     * @return array<int, array<string, mixed>>|null
     */
    private function read(string|false $json): ?array
    {
        $visits = json_decode((string) $json, true);

        return is_array($visits) ? $visits : null;
    }

    private function path(): string
    {
        return config('kellari.connections_log');
    }
}
