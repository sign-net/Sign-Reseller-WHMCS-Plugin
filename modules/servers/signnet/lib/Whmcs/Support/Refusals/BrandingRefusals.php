<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Support\Refusals;

use SignNet\ResellerApi\Exception\ErrorCode;

/**
 * What to tell an administrator when Sign.net refuses a portal's colours, logos or links.
 */
final class BrandingRefusals
{
    /** Error code => text. */
    public const TEXTS = [
        ErrorCode::INVALID_COLOR => 'Sign.net refused a portal colour. Enter it in hex, such as #1976d2; a new '
            . 'portal takes its colours from the addon\'s settings.',
        ErrorCode::INVALID_URL => 'Sign.net refused a web address. Enter it in full, such as '
            . 'https://help.example.com; a new portal takes its web addresses from the addon\'s settings.',
        ErrorCode::INVALID_IMAGE => 'Sign.net could not read that image, or it is larger than 4096 × 4096 pixels. '
            . 'Choose another.',
    ];
}
