<?php

namespace App\Support;

/**
 * What is running: the commit that is checked out and the operating system.
 */
class Version
{
    /**
     * Short hash of the current commit. Read from the files in .git, because
     * git refuses to run in a repository that belongs to another user, which
     * is the case for the web server. Null when installed without git.
     */
    public static function commit(?string $git = null): ?string
    {
        $git ??= base_path('.git');
        $head = trim((string) @file_get_contents("{$git}/HEAD"));

        if (str_starts_with($head, 'ref: ')) {
            $ref = substr($head, 5);
            $head = trim((string) @file_get_contents("{$git}/{$ref}"));

            // git moves branches that haven't changed for a while into one file.
            if ($head === '' && preg_match('/^([0-9a-f]{40,64}) '.preg_quote($ref, '/').'$/m', (string) @file_get_contents("{$git}/packed-refs"), $match)) {
                $head = $match[1];
            }
        }

        return preg_match('/^[0-9a-f]{40,64}$/', $head) ? substr($head, 0, 7) : null;
    }

    /**
     * Name and version of the operating system, e.g. "Debian GNU/Linux 13 (trixie)".
     */
    public static function os(string $file = '/etc/os-release'): string
    {
        return preg_match('/^PRETTY_NAME=(["\']?)(.+)\1$/m', (string) @file_get_contents($file), $match) ? $match[2] : PHP_OS_FAMILY;
    }

    /**
     * Both together with the name of the app, for below every page.
     */
    public static function label(): string
    {
        return implode(' · ', array_filter([trim(config('app.name').' '.self::commit()), self::os()]));
    }
}
