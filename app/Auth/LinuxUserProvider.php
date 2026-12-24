<?php

namespace App\Auth;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

/**
 * Logs people in with their Linux account. The password is checked by PAM
 * through pwauth, a small setuid helper made for web servers, so the app never
 * needs access to /etc/shadow.
 */
class LinuxUserProvider implements UserProvider
{
    /**
     * Called on every request, so removing someone from the login group or
     * deleting the account ends their session too.
     */
    public function retrieveById($identifier): ?Authenticatable
    {
        $user = $this->find($identifier);

        return $user && $this->mayLogIn($user) ? $user : null;
    }

    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials): ?Authenticatable
    {
        $name = $credentials['username'] ?? null;

        // Not looked up here. A name that doesn't exist goes through the same
        // check, so how long it takes doesn't tell which names do.
        return is_string($name) && preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.@-]*\$?$/D', $name) ? new LinuxUser($name) : null;
    }

    public function validateCredentials(Authenticatable $user, #[\SensitiveParameter] array $credentials): bool
    {
        $name = $user->getAuthIdentifier();
        $password = $credentials['password'] ?? null;

        // pwauth reads the name and the password as one line each.
        if (! is_string($password) || $password === '' || preg_match('/[\r\n\0]/', $password)) {
            return false;
        }

        $result = Process::timeout(30)->input("{$name}\n{$password}\n")->run([config('kellari.login.helper')]);

        if (! $result->successful()) {
            // 1 and 2 are a wrong name or password, anything else is a refused
            // account (e.g. root, expired) or a broken installation.
            if (! in_array($result->exitCode(), [1, 2], true)) {
                Log::error("Login: pwauth failed for {$name} with exit code {$result->exitCode()}: ".trim($result->errorOutput()));
            }

            return false;
        }

        if (! $this->mayLogIn($user)) {
            Log::warning("Login: {$name} gave the right password but is not in the group ".config('kellari.login.group'));

            return false;
        }

        return true;
    }

    public function retrieveByToken($identifier, #[\SensitiveParameter] $token): ?Authenticatable
    {
        return null;
    }

    public function updateRememberToken(Authenticatable $user, #[\SensitiveParameter] $token): void
    {
    }

    public function rehashPasswordIfRequired(Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false): void
    {
    }

    private function find(mixed $name): ?LinuxUser
    {
        $account = is_string($name) && $name !== '' ? posix_getpwnam($name) : false;

        return $account && $account['name'] === $name ? new LinuxUser($name) : null;
    }

    /**
     * Whether the user is in the login group, as a listed member or through
     * their primary group. An unknown group lets nobody in.
     */
    private function mayLogIn(LinuxUser $user): bool
    {
        $group = posix_getgrnam((string) config('kellari.login.group'));

        return $group && $this->find($user->name) && (in_array($user->name, $group['members'], true)
            || (posix_getpwnam($user->name)['gid'] ?? null) === $group['gid']);
    }
}
