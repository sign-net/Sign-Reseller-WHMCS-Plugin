<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Customer;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\ErrorCode;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\People\PeopleException;
use SignNet\Whmcs\Support\ErrorText;
use SignNet\Whmcs\Support\Notice;

/**
 * What to tell a customer whose change to their portal failed. A refusal they can do something about is explained
 * to them; any other is for an administrator, so the activity log says what it was.
 */
final class CustomerRefusal
{
    private const FAILED = 'We could not finish that right now. Check what is shown below before you try again.';

    /** Error code => text. */
    private const TEXTS = [
        ErrorCode::SEAT_QUOTA_REACHED => PeopleException::NO_SEATS_FREE,
        ErrorCode::USER_NOT_FOUND => PeopleException::NOT_ON_PORTAL,
        ErrorCode::CANNOT_REMOVE_OWNER => 'The portal\'s administrators cannot be removed here.',
        ErrorCode::TOO_FREQUENT => 'They were sent that email recently. Give it time to arrive before you send '
            . 'another.',
        ErrorCode::INVALID_IMAGE => 'That image could not be read, or it is larger than 4096 × 4096 pixels, so '
            . 'nothing was changed. Choose another.',
    ];

    public static function notice(ApiException $exception, ServiceLink $link, int $clientId): Notice
    {
        $text = self::TEXTS[$exception->errorCode ?? ''] ?? null;
        if ($text === null) {
            logActivity(sprintf(
                'Sign.net: a change the customer made to the portal of service #%d failed: %s',
                $link->serviceId,
                ErrorText::describe($exception),
            ), $clientId);
        }

        return Notice::notDone($text ?? self::FAILED);
    }
}
