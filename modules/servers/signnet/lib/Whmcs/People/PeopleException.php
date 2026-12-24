<?php

declare(strict_types=1);

namespace SignNet\Whmcs\People;

/**
 * A change to a portal's people that was not made. The message is fit for a customer to read.
 */
final class PeopleException extends \RuntimeException
{
    /** Sign.net refuses the same with SEAT_QUOTA_REACHED, and USER_NOT_FOUND. */
    public const NO_SEATS_FREE = 'The package has no seats free, so nobody was added. Add seats to it, or remove '
        . 'someone first.';
    public const NOT_ON_PORTAL = 'That person is not on the portal any more.';

    public static function notEnoughSeats(int $needed, int $free): self
    {
        if ($free === 0) {
            return new self(self::NO_SEATS_FREE);
        }

        return new self(sprintf(
            'These people need %d seats and the package has %d free, so nobody was added. Add seats to it, or list '
            . 'fewer people.',
            $needed,
            $free,
        ));
    }

    public static function busy(): self
    {
        return new self('Someone else is adding people to this portal. Try again in a moment.');
    }

    public static function noSuchPerson(): self
    {
        return new self(self::NOT_ON_PORTAL);
    }

    public static function nobodyListed(): self
    {
        return new self('List at least one person: a first name, a last name and an email address on each line, '
            . 'separated by commas.');
    }

    public static function tooMany(int $most): self
    {
        return new self(sprintf('List at most %d people at a time.', $most));
    }
}
