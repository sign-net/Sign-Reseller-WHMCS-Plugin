<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Branding;

/**
 * A change to how a portal looks that was not made. The message is fit for a customer to read.
 */
final class BrandingException extends \RuntimeException
{
    public static function notAColor(string $label): self
    {
        return new self(sprintf('%s is not a colour in hex, such as #1976d2, so nothing was changed.', $label));
    }

    public static function nothingChanged(): self
    {
        return new self('Nothing was changed.');
    }

    public static function noLogo(): self
    {
        return new self('Choose a logo to upload.');
    }

    public static function tooLarge(): self
    {
        return new self('A logo can be at most 1 MB, so nothing was changed.');
    }

    public static function notALogo(): self
    {
        return new self('A logo must be a PNG, JPEG, GIF or SVG image, so nothing was changed.');
    }

    public static function notReceived(): self
    {
        return new self('The logo did not arrive whole, so nothing was changed. Try again.');
    }
}
