<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Customer;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\ErrorCode;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Support\ErrorText;
use SignNet\Whmcs\Support\Notice;
use SignNet\Whmcs\Support\Texts;

/**
 * What to tell a customer whose change to their portal failed. A refusal they can do something about is explained
 * to them; any other is for an administrator, so the activity log says what it was.
 */
final class CustomerRefusal
{
    /** Error code => the text's key. */
    private const TEXTS = [
        ErrorCode::SEAT_QUOTA_REACHED => 'signnet_people_no_seats_free',
        ErrorCode::USER_NOT_FOUND => 'signnet_people_gone',
        ErrorCode::CANNOT_REMOVE_OWNER => 'signnet_people_admin_stays',
        ErrorCode::TOO_FREQUENT => 'signnet_people_email_too_soon',
        ErrorCode::INVALID_IMAGE => 'signnet_branding_unreadable_image',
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

        return Notice::notDone(Texts::forCustomer()->get($text ?? 'signnet_change_failed'));
    }
}
