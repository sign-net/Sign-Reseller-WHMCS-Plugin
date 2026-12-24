<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Support\Refusals;

use SignNet\ResellerApi\Exception\ErrorCode;

/**
 * What to tell an administrator when Sign.net refuses a portal's colours, logos or links.
 */
final class BrandingRefusals
{
    private const ONE_OF_EACH = 'Upload at most one header logo and one sign-in logo at a time.';

    /** Error code => text. */
    public const TEXTS = [
        ErrorCode::INVALID_COLOR => 'Sign.net refused a portal colour. Enter it in hex, such as #1976d2; a new '
            . 'portal takes its colours from the addon\'s settings.',
        ErrorCode::INVALID_URL => 'Sign.net refused a web address. Enter it in full, such as '
            . 'https://help.example.com; a new portal takes its web addresses from the addon\'s settings.',
        ErrorCode::TOO_MANY_SOCIAL_LINKS => 'A portal can have at most 20 social links.',
        ErrorCode::NO_FILES => 'Choose a logo to upload.',
        ErrorCode::INVALID_IMAGE_TYPE => 'A logo must be a PNG, JPEG, SVG or GIF image.',
        ErrorCode::INVALID_IMAGE => 'Sign.net could not read that image, or it is larger than 4096 × 4096 pixels. '
            . 'Choose another.',
        ErrorCode::LIMIT_FILE_SIZE => 'A logo can be at most 1 MB.',
        ErrorCode::LIMIT_FILE_COUNT => self::ONE_OF_EACH,
        ErrorCode::LIMIT_UNEXPECTED_FILE => self::ONE_OF_EACH,
        ErrorCode::INVALID_DATA => 'Sign.net could not read what was sent with the logo. Reload the page, then try '
            . 'again.',
        ErrorCode::DOMAIN_EMPTY => 'Sign.net was not told which portal to change.',
        ErrorCode::SAME_DOMAIN => 'Choose two different portals.',
    ];
}
