<?php

namespace App\Services;

use App\Nas\Share;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

/**
 * Makes sure a shared folder can be read and written. All access goes through
 * the web server user: the file browser runs as it, and the generated Samba
 * and NFS configuration maps everyone to it. So that user, and minidlna for
 * DLNA, are the only ones that need permissions on the folder.
 */
class ShareAccess
{
    /**
     * @return string|null what went wrong, if anything
     */
    public function grant(Share $share): ?string
    {
        if (! $command = config('kellari.grant_command')) {
            return null;
        }

        $result = Process::timeout(60)->run([
            ...explode(' ', $command), $share->path, ...($share->protocol === 'dlna' ? ['dlna'] : []),
        ]);

        clearstatcache();
        $accessible = is_readable($share->path) && is_writable($share->path);

        // Drives without ACLs (FAT, exFAT, NTFS) have the same permissions
        // everywhere, set when mounting, so the folder tells enough.
        if ($accessible && ($result->successful() || $result->exitCode() === 3)) {
            return null;
        }

        $error = trim($result->errorOutput());

        $problem = match (true) {
            $result->exitCode() === 3 => 'the drive has no Linux permissions. Mount it with the option uid='.config('kellari.user').'.',
            // What sudo says when no rule allows the command.
            str_contains($error, 'a password is required') => file_exists('/.dockerenv')
                ? 'the container is out of date. Run "docker compose up --build -d", then press Re-apply Config.'
                : 'Kellari may not run kellari-grant yet. Install deploy/kellari-grant and deploy/sudoers (see README.md), then press Re-apply Config.',
            default => $error ?: 'the folder is still not readable and writable. The drive may be mounted read-only.',
        };

        Log::error("Share permissions: {$share->path}: {$problem}");

        return "Permissions of {$share->path}: {$problem}";
    }
}
