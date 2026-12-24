<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Branding;

use SignNet\Whmcs\Support\TextException;

/**
 * A change to how a portal looks that was not made.
 */
final class BrandingException extends TextException
{
    /**
     * @param string $color What the colour is called.
     */
    public static function notAColor(string $color): self
    {
        return new self('signnet_branding_not_a_colour', ['colour' => $color]);
    }

    public static function nothingChanged(): self
    {
        return new self('signnet_branding_nothing_changed');
    }

    public static function noLogo(): self
    {
        return new self('signnet_branding_no_logo');
    }

    public static function tooLarge(): self
    {
        return new self('signnet_branding_logo_too_large');
    }

    public static function notALogo(): self
    {
        return new self('signnet_branding_not_a_logo');
    }

    public static function notReceived(): self
    {
        return new self('signnet_branding_not_received');
    }
}
