<?php

declare(strict_types=1);

namespace SignNet\Whmcs\People;

use SignNet\ResellerApi\Model\PortalUser;
use SignNet\Whmcs\Support\Texts;

/**
 * What a person's role on a portal is called.
 */
final class RoleName
{
    private const NAMES = [
        PortalUser::ROLE_OWNER => 'signnet_role_owner',
        PortalUser::ROLE_ADMIN => 'signnet_role_admin',
        PortalUser::ROLE_MEMBER => 'signnet_role_member',
    ];

    public static function of(PortalUser $person, Texts $texts = new Texts()): string
    {
        return isset(self::NAMES[$person->role]) ? $texts->get(self::NAMES[$person->role]) : $person->role;
    }
}
