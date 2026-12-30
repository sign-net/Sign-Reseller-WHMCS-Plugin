<?php

declare(strict_types=1);

namespace WHMCS\User;

use SignNet\Tests\Support\WhmcsFake;

/**
 * Someone who signs in to WHMCS's admin area, with what their role allows.
 */
final class Admin
{
    /**
     * @param list<string> $permissions
     */
    public function __construct(private readonly array $permissions)
    {
    }

    public static function getAuthenticatedUser(): ?self
    {
        return WhmcsFake::$admin;
    }

    public function hasPermission(int|string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }
}
