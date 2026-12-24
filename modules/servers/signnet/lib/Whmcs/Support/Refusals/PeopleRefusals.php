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
        ErrorCode::NAME_TOO_LONG => 'A first or a last name can be at most 50 characters long.',
        ErrorCode::NO_PEOPLE => 'List at least one person.',
        ErrorCode::DUPLICATE_EMAIL => 'That email address is listed more than once.',
        ErrorCode::TOO_MANY_PEOPLE => 'Sign.net takes at most 500 people at once. Split the list, and add it in '
            . 'parts.',
        ErrorCode::ALREADY_IN_DOMAIN => 'That person is already on the portal.',
        ErrorCode::SEAT_QUOTA_REACHED => 'The portal has taken every seat its package allows. Add seats to its '
            . 'package first.',
        ErrorCode::USER_NOT_FOUND => 'That person is not on the portal. They may have been removed.',
        ErrorCode::CANNOT_REMOVE_OWNER => 'Sign.net does not remove a portal\'s owner or another of its '
            . 'administrators.',
    ];
}
