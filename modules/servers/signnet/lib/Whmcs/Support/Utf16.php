<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Support;

/**
 * Lengths as Sign.net's JavaScript backend measures them: in UTF-16 code units, where a character
 * outside the Basic Multilingual Plane (most emoji, rarer CJK) counts twice.
 */
final class Utf16
{
    /** The length in UTF-8 of a character outside the Basic Multilingual Plane, and of no other. */
    private const BYTES_OUTSIDE_THE_PLANE = 4;

    /**
     * $text cut, at a character boundary, to at most $maxUnits UTF-16 code units. Text that is not valid UTF-8 is
     * left alone: the request it is for refuses it, and says so.
     */
    public static function truncate(string $text, int $maxUnits): string
    {
        $characters = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if ($characters === false) {
            return $text;
        }
        $kept = '';
        $units = 0;
        foreach ($characters as $character) {
            $units += strlen($character) === self::BYTES_OUTSIDE_THE_PLANE ? 2 : 1;
            if ($units > $maxUnits) {
                break;
            }
            $kept .= $character;
        }

        return $kept;
    }
}
