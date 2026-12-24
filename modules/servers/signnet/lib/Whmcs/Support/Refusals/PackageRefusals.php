<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Support\Refusals;

use SignNet\ResellerApi\Exception\ErrorCode;

/**
 * What to tell an administrator when Sign.net refuses a package or an add-on: to keep it in the catalogue, or
 * to give it to a portal.
 */
final class PackageRefusals
{
    /** The plan is re-read on every run, so running again works from what the portal holds now. */
    private const RUN_AGAIN = 'Run the action again to bring the portal in line with its product.';
    private const NOT_CONFIRMED = 'Sign.net did not accept the confirmation to go past the allowance, or it '
        . 'expired. Try again.';

    /** Error code => text. */
    public const TEXTS = [
        ErrorCode::EMPTY_CODE => 'Enter a code.',
        ErrorCode::EMPTY_NAME => 'Enter a name.',
        ErrorCode::DUPLICATE_ITEM => 'Each item can be listed only once.',
        ErrorCode::NO_GRANTS => 'An add-on must grant at least one item.',
        ErrorCode::CODE_IN_USE => 'That code is taken by one of your packages or add-ons, archived ones included; '
            . 'a code can never be reused.',
        ErrorCode::CATALOGUE_FULL => 'You have reached Sign.net\'s limit of 100 packages or 100 add-ons; archived '
            . 'ones count too.',
        ErrorCode::ADDON_IN_USE => 'This add-on has been attached to a portal, so what it grants can no longer '
            . 'change. Its price still can.',
        // Sign.net never deletes a package or an add-on, so one it cannot find is another account's.
        ErrorCode::PACKAGE_NOT_FOUND => 'The Sign.net package is not in the reseller account the server\'s API key '
            . 'belongs to. If a product is set to it, choose another in the product\'s Module Settings.',
        ErrorCode::ADDON_NOT_FOUND => 'The Sign.net add-on is not in the reseller account the server\'s API key '
            . 'belongs to.',
        ErrorCode::PACKAGE_INACTIVE => 'The Sign.net package set on this product is archived.',
        ErrorCode::ADDON_INACTIVE => 'An add-on this product sells is archived in Sign.net.',
        ErrorCode::NO_SUBSCRIPTION => 'Sign.net has not put your reseller account on a plan, so no package can be '
            . 'assigned. Contact Sign.net.',
        ErrorCode::NOT_ASSIGNED => 'The portal holds no package.',
        ErrorCode::ALREADY_ASSIGNED => 'The portal already holds a package; it may have been given one in your '
            . 'Sign.net console meanwhile. ' . self::RUN_AGAIN . ' If the answer stays the same, the package is from '
            . 'the reseller account the portal was in before, and only Sign.net can end that one.',
        ErrorCode::ALREADY_ATTACHED => 'That add-on is already attached to the portal; it may have been attached '
            . 'in your Sign.net console meanwhile. ' . self::RUN_AGAIN,
        ErrorCode::INVALID_QUANTITY => 'Sign.net refused the add-on\'s quantity: it must be at least 1, and the '
            . 'add-on may grant no more than 10,000,000 of any item in all.',
        ErrorCode::CONFIRMATION_INVALID => self::NOT_CONFIRMED,
        ErrorCode::CONFIRMATION_EXPIRED => self::NOT_CONFIRMED,
    ];
}
