<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Support;

use WHMCS\User\Admin;

/**
 * What the signed-in administrator's role allows in WHMCS. WHMCS does not say that its own API checks the role.
 */
final class AdminPermission
{
    /**
     * @param string $permission As WHMCS names it under Administrator Roles, such as "Add New Order".
     */
    public static function has(string $permission): bool
    {
        return Admin::getAuthenticatedUser()?->hasPermission($permission) === true;
    }
}
