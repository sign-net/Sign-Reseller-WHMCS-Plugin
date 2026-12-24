<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin;

/**
 * Reads how many of an item a package includes or an add-on grants. Sign.net's refusal of a quantity
 * above its ceiling names the field as its API does ("items.0.includedQty"), so the form refuses it
 * first and names the field by its label.
 */
final class ItemQuantity
{
    public const MAXIMUM = 10_000_000;

    /**
     * @throws \InvalidArgumentException Naming the field, when the text is not a whole number or is
     *     above the ceiling.
     */
    public static function read(string $label, string $text): int
    {
        $quantity = FormNumbers::wholeNumber($label, $text);
        if ($quantity > self::MAXIMUM) {
            throw new \InvalidArgumentException(
                sprintf('%s can be at most %s.', $label, number_format(self::MAXIMUM)),
            );
        }

        return $quantity;
    }
}
