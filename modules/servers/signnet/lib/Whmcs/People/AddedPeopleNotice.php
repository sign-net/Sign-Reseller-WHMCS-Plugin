<?php

declare(strict_types=1);

namespace SignNet\Whmcs\People;

use SignNet\ResellerApi\Model\AddedPeople;
use SignNet\ResellerApi\Model\AddedPerson;

/**
 * What to tell whoever added people to a portal: what became of them, and who could not be added.
 */
final class AddedPeopleNotice
{
    /** Outcome => what to say of one person, and of several. */
    private const TEXTS = [
        AddedPerson::CREATED => [
            '%s was added, and is sent an email with a link to set a password.',
            '%d people were added, and are each sent an email with a link to set a password.',
        ],
        AddedPerson::PROMOTED => [
            '%s, who has signed documents here before, was added, and is sent an email with a link to set a password.',
            '%d people who have signed documents here before were added, and are each sent an email with a link to '
                . 'set a password.',
        ],
        AddedPerson::RESTORED => [
            '%s is back on the portal, under the name they had there before. They are not sent an email: if they have '
                . 'no password yet, email them a link to set one.',
            '%d people are back on the portal, under the names they had there before. They are not sent an email: '
                . 'email those who have no password yet a link to set one.',
        ],
        AddedPerson::MADE_ADMIN => [
            '%s was on the portal already, and is now one of its administrators.',
            '%d people were on the portal already, and are now among its administrators.',
        ],
        AddedPerson::ALREADY_SEATED => [
            '%s is on the portal already.',
            '%d people are on the portal already.',
        ],
    ];

    /** Of anyone else, the texts above say whether they are an administrator, or they were one before. */
    private const NEWCOMERS = [AddedPerson::CREATED, AddedPerson::PROMOTED, AddedPerson::RESTORED];

    private const PROBLEMS = [
        AddedPerson::INVALID_EMAIL => 'is not an email address.',
        AddedPerson::INVALID_NAME => 'needs a first and a last name, each of at most 50 characters.',
        AddedPerson::DUPLICATE_EMAIL => 'was listed more than once.',
    ];

    /**
     * @return list<string>
     */
    public static function done(AddedPeople $added): array
    {
        $lines = [];
        foreach (self::TEXTS as $outcome => [$one, $several]) {
            $people = array_values(array_filter(
                $added->people,
                static fn (AddedPerson $person): bool => $person->outcome === $outcome,
            ));
            if ($people !== []) {
                $lines[] = count($people) === 1
                    ? sprintf($one, $people[0]->email)
                    : sprintf($several, count($people));
            }
        }
        foreach ($added->people as $person) {
            if ($person->isAdmin && in_array($person->outcome, self::NEWCOMERS, true)) {
                $lines[] = $person->email . ' is one of the portal\'s administrators.';
            }
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    public static function notDone(AddedPeople $added): array
    {
        $lines = [];
        foreach ($added->people as $person) {
            if ($person->outcome === null) {
                $lines[] = $person->email . ' ' . (self::PROBLEMS[$person->problem ?? ''] ?? 'could not be added.');
            }
        }

        return $lines;
    }
}
