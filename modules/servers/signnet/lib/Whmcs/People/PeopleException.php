<?php

declare(strict_types=1);

namespace SignNet\Whmcs\People;

use SignNet\Whmcs\Support\TextException;

/**
 * A change to a portal's people that was not made.
 */
final class PeopleException extends TextException
{
    public static function notEnoughSeats(int $needed, int $free): self
    {
        return $free === 0
            ? new self('signnet_people_no_seats_free')
            : new self('signnet_people_too_few_seats', ['needed' => $needed, 'free' => $free]);
    }

    public static function busy(): self
    {
        return new self('signnet_people_busy');
    }

    public static function noSuchPerson(): self
    {
        return new self('signnet_people_gone');
    }

    public static function nobodyListed(): self
    {
        return new self('signnet_people_nobody_listed');
    }

    public static function tooMany(int $most): self
    {
        return new self('signnet_people_too_many', ['most' => $most]);
    }
}
