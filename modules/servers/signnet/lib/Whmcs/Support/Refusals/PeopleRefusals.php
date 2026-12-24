<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Support\Refusals;

use SignNet\ResellerApi\Exception\ErrorCode;

/**
 * What to tell an administrator when Sign.net refuses a change to the people on a portal.
 */
final class PeopleRefusals
{
    /** Error code => text. */
    public const TEXTS = [
        ErrorCode::INVALID_EMAIL => 'Sign.net refused the email address. Enter one address, such as '
            . 'ada@example.com.',
        ErrorCode::INVALID_NAME => 'Sign.net refused the name. Enter a first and a last name, each of at most 50 '
            . 'characters, without tabs or line breaks.',
        ErrorCode::SEAT_QUOTA_REACHED => 'The portal has taken every seat its package allows. Give it more seats '
            . 'first, with an add-on or a larger package.',
        ErrorCode::USER_NOT_FOUND => 'That person is not on the portal. They may have been removed.',
        ErrorCode::CANNOT_REMOVE_OWNER => 'Sign.net does not remove a portal\'s owner or another of its '
            . 'administrators.',
    ];
}
