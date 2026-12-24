<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Support\Refusals;

use SignNet\ResellerApi\Exception\ErrorCode;

/**
 * What to tell an administrator when Sign.net refuses to make a portal, or to act on one.
 */
final class PortalRefusals
{
    private const NOT_YOURS = 'Sign.net refused: that is not one of your live portals. It may have been deleted in '
        . 'your Sign.net console.';

    /** Error code => text. */
    public const TEXTS = [
        ErrorCode::OWNER_INVALID_EMAIL => 'Sign.net refused the client\'s email address for the portal owner. '
            . 'Correct it on the client\'s profile, then run Create again.',
        ErrorCode::OWNER_INVALID_NAME => 'Sign.net refused the client\'s name for the portal owner: it needs a '
            . 'first and a last name. Correct the client\'s profile, then run Create again.',
        ErrorCode::DOMAIN_INVALID => 'Sign.net refused the portal address. Use a hostname such as '
            . 'sign.example.com in the service\'s Portal address field.',
        ErrorCode::HOST_RESERVED => 'Sign.net keeps that portal address for itself. Ask the customer for another.',
        ErrorCode::HOST_UNDER_BASE => 'Sign.net does not give a portal an address under its own domain. Ask the '
            . 'customer for an address on a domain of their own, such as sign.example.com.',
        ErrorCode::HOST_TAKEN => 'That portal address is already in use on Sign.net.',
        ErrorCode::PRIVATE_LABEL_LIMIT_REACHED => 'Your reseller account has as many live portals as Sign.net '
            . 'allows it. Terminate portals that are no longer needed, or ask Sign.net to raise the limit, then '
            . 'run Create again.',
        ErrorCode::SUSPENDED_BY_PLATFORM => 'Sign.net suspended this portal, and only Sign.net can lift it.',
        ErrorCode::INVALID_TARGET => self::NOT_YOURS,
        ErrorCode::DOMAIN_NOT_FOUND => self::NOT_YOURS,
        // Said of a portal named by its address: a refused key never reaches these texts.
        ErrorCode::UNAUTHORIZED => self::NOT_YOURS,
        ErrorCode::NOT_A_PRIVATE_LABEL => 'Sign.net deletes only portals, and that is not one. Check which portal '
            . 'the service is linked to.',
    ];
}
