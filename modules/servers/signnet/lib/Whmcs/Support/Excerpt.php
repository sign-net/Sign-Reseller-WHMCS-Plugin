<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Support;

/**
 * The start of a text from elsewhere, for a message that quotes it.
 */
final class Excerpt
{
    /**
     * $text whole, or cut to $maxLength characters of which the last is "…".
     *
     * @param string $text Valid UTF-8.
     */
    public static function of(string $text, int $maxLength): string
    {
        return (string) preg_replace(sprintf('/^(.{%d}).{2,}$/Dsu', $maxLength - 1), '$1…', $text);
    }
}
