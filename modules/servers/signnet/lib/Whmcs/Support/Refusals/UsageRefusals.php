<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Support\Refusals;

use SignNet\ResellerApi\Exception\ErrorCode;

/**
 * What to tell an administrator when Sign.net refuses to report usage or points for what was asked.
 */
final class UsageRefusals
{
    /** Error code => text. */
    public const TEXTS = [
        ErrorCode::INVALID_PERIOD => 'Sign.net refused the months asked for. Choose months that have begun, and at '
            . 'most 13 at once.',
        ErrorCode::INVALID_WINDOW => 'Sign.net refused the dates asked for: the first must be before the last.',
        ErrorCode::INVALID_QUERY => 'Sign.net refused the page or the item asked for. Go back to the first page, '
            . 'then try again.',
    ];
}
