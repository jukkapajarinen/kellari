<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * What people did in Kellari, for the Logs page. Kept in a file with one JSON
 * object per line. Never put passwords or camera addresses in it: the
 * addresses can contain a password.
 */
class ActionLog
{
    /**
     * Some ten thousand actions. The oldest half is dropped at this size.
     */
    private const MAX_BYTES = 1_500_000;

    /**
     * @param  string|null  $user  who did it, if not the one logged in
     */
    public static function record(string $action, ?string $user = null, bool $failed = false): void
    {
        $console = app()->runningInConsole();

        $line = json_encode([
            'time' => time(),
            'user' => $user ?? Auth::user()?->name ?? ($console ? (getenv('SUDO_USER') ?: posix_getpwuid(posix_geteuid())['name'] ?? '') : ''),
            'from' => $console ? 'Command line' : request()->ip(),
            'action' => $action,
            'failed' => $failed,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)."\n";

        // The action itself is already done, so a full disk must not make it look failed.
        $file = @fopen(self::path(), 'c+b');

        if (! $file || ! flock($file, LOCK_EX)) {
            Log::warning('Actions: '.self::path().' is not writable.');

            return;
        }

        if (fstat($file)['size'] > self::MAX_BYTES) {
            fseek($file, intdiv(self::MAX_BYTES, 2));
            fgets($file);
            $newest = stream_get_contents($file);
            ftruncate($file, 0);
            rewind($file);
            fwrite($file, $newest);
        }

        fseek($file, 0, SEEK_END);

        if (@fwrite($file, $line) !== strlen($line)) {
            Log::warning('Actions: could not write to '.self::path().'.');
        }

        fclose($file);
    }

    /**
     * "name: Old → New" for every value that differs, as the end of a sentence.
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @param  array<string, string>  $labels  what to call each value; others are left out
     */
    public static function changes(array $old, array $new, array $labels): string
    {
        $show = fn (mixed $value) => is_bool($value) ? ($value ? 'yes' : 'no') : (($value ?? '') === '' ? 'none' : (string) $value);

        return collect($labels)
            ->filter(fn (string $label, string $key) => $show($old[$key] ?? null) !== $show($new[$key] ?? null))
            ->map(fn (string $label, string $key) => "{$label}: {$show($old[$key] ?? null)} → {$show($new[$key] ?? null)}")
            ->implode(', ');
    }

    /**
     * One page of actions, newest first, and the number of all actions.
     *
     * @return array{Collection<int, array{time: int, user: string, from: string, action: string, failed: bool}>, int}
     */
    public static function page(int $page, int $size): array
    {
        $file = @fopen(self::path(), 'rb');

        if (! $file) {
            return [collect(), 0];
        }

        flock($file, LOCK_SH);
        $lines = array_filter(explode("\n", stream_get_contents($file)));
        fclose($file);

        $entries = collect(array_slice(array_reverse($lines), ($page - 1) * $size, $size))
            ->map(fn (string $line) => json_decode($line, true))
            ->filter(fn (mixed $entry) => isset($entry['time'], $entry['action']));

        return [$entries, count($lines)];
    }

    private static function path(): string
    {
        return config('kellari.action_log');
    }
}
