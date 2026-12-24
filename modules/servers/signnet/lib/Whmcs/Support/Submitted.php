<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Support;

/**
 * What was typed in a form. WHMCS HTML-encodes request variables before a module sees them, so they are decoded
 * here, and what was typed ("Docs & Seats") is what reaches Sign.net. A browser counts a line break as one
 * character but submits two (CR LF), so a text it accepts would be over Sign.net's limit: line breaks are kept as
 * one.
 */
final class Submitted
{
    /**
     * @param array<mixed> $fields The submitted form, or the query string.
     *
     * @return string Trimmed; empty when there is no such field.
     */
    public static function text(array $fields, string $name): string
    {
        return self::decode($fields[$name] ?? null);
    }

    /**
     * @param array<mixed> $fields
     *
     * @return array<mixed> The fields of a group such as colors[top_bar]; empty when there is no such group.
     */
    public static function group(array $fields, string $name): array
    {
        return is_array($fields[$name] ?? null) ? $fields[$name] : [];
    }

    public static function decode(mixed $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        return is_string($value)
            ? trim(str_replace(["\r\n", "\r"], "\n", htmlspecialchars_decode($value, ENT_QUOTES)))
            : '';
    }
}
