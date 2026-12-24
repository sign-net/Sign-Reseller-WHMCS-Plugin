<?php

declare(strict_types=1);

namespace SignNet\Whmcs\People;

use SignNet\ResellerApi\Model\PortalUser;

/**
 * What a person's role on a portal is called.
 */
final class RoleName
{
    private const NAMES = [
        PortalUser::ROLE_OWNER => 'Owner',
        PortalUser::ROLE_ADMIN => 'Administrator',
        PortalUser::ROLE_MEMBER => 'Member',
    ];

    public static function of(PortalUser $person): string
    {
        return self::NAMES[$person->role] ?? $person->role;
    }
}
