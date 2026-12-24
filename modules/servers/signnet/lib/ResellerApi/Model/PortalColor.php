<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Model;

/**
 * The colours of a portal, by the names Sign.net takes them under. Each is written in hex, #rgb or #rrggbb.
 */
final class PortalColor
{
    public const PRIMARY = 'colorPrimary';
    public const PRIMARY_TEXT = 'colorPrimaryForeground';
    public const ACCENT = 'colorAccent';
    public const ACCENT_TEXT = 'colorAccentForeground';
    public const TOP_BAR = 'colorAppBarBackground';
    public const FOOTER = 'colorFooterBackground';

    public const ALL = [
        self::PRIMARY,
        self::PRIMARY_TEXT,
        self::ACCENT,
        self::ACCENT_TEXT,
        self::TOP_BAR,
        self::FOOTER,
    ];

    public static function isHex(string $color): bool
    {
        return preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/iD', $color) === 1;
    }

    /**
     * @return string A colour written #rgb, as #rrggbb; any other text as it is.
     */
    public static function sixDigits(string $color): string
    {
        return self::isHex($color) ? (string) preg_replace('/^#(.)(.)(.)$/', '#$1$1$2$2$3$3', $color) : $color;
    }
}
