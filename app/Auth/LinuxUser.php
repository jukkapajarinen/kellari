<?php

namespace App\Auth;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * An account on this machine. Nothing about it is stored by Kellari; the
 * session holds only the user name.
 */
class LinuxUser implements Authenticatable
{
    public function __construct(public readonly string $name)
    {
    }

    public function getAuthIdentifierName(): string
    {
        return 'name';
    }

    public function getAuthIdentifier(): string
    {
        return $this->name;
    }

    /**
     * Only PAM knows the password.
     */
    public function getAuthPasswordName(): string
    {
        return 'password';
    }

    public function getAuthPassword(): string
    {
        return '';
    }

    /**
     * There is nowhere to keep a "remember me" token.
     */
    public function getRememberToken(): ?string
    {
        return null;
    }

    public function setRememberToken($value): void
    {
    }

    public function getRememberTokenName(): string
    {
        return '';
    }
}
