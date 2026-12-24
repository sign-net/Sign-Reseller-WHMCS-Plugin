<?php

declare(strict_types=1);

namespace SignNet\Whmcs\People;

use SignNet\ResellerApi\Model\AddedPeople;
use SignNet\ResellerApi\Model\AddedPerson;
use SignNet\Whmcs\Support\Texts;

/**
 * What to tell whoever added people to a portal: what became of them, and who could not be added.
 */
final class AddedPeopleNotice
{
    /** Outcome => what to say of one person, and of several. */
    private const TEXTS = [
        AddedPerson::CREATED => ['signnet_people_added_one', 'signnet_people_added_several'],
        AddedPerson::PROMOTED => ['signnet_people_promoted_one', 'signnet_people_promoted_several'],
        AddedPerson::RESTORED => ['signnet_people_restored_one', 'signnet_people_restored_several'],
        AddedPerson::MADE_ADMIN => ['signnet_people_made_admin_one', 'signnet_people_made_admin_several'],
        AddedPerson::ALREADY_SEATED => ['signnet_people_already_one', 'signnet_people_already_several'],
    ];

    /** Of anyone else, the texts above say whether they are an administrator, or they were one before. */
    private const NEWCOMERS = [AddedPerson::CREATED, AddedPerson::PROMOTED, AddedPerson::RESTORED];

    private const PROBLEMS = [
        AddedPerson::INVALID_EMAIL => 'signnet_people_invalid_email',
        AddedPerson::INVALID_NAME => 'signnet_people_invalid_name',
        AddedPerson::DUPLICATE_EMAIL => 'signnet_people_listed_twice',
    ];

    /**
     * @return list<string>
     */
    public static function done(AddedPeople $added, Texts $texts): array
    {
        $lines = [];
        foreach (self::TEXTS as $outcome => [$one, $several]) {
            $people = array_values(array_filter(
                $added->people,
                static fn (AddedPerson $person): bool => $person->outcome === $outcome,
            ));
            if ($people !== []) {
                $lines[] = count($people) === 1
                    ? $texts->get($one, ['email' => $people[0]->email])
                    : $texts->get($several, ['count' => count($people)]);
            }
        }
        foreach ($added->people as $person) {
            if ($person->isAdmin && in_array($person->outcome, self::NEWCOMERS, true)) {
                $lines[] = $texts->get('signnet_people_is_admin', ['email' => $person->email]);
            }
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    public static function notDone(AddedPeople $added, Texts $texts): array
    {
        $lines = [];
        foreach ($added->people as $person) {
            if ($person->outcome === null) {
                $problem = self::PROBLEMS[$person->problem ?? ''] ?? 'signnet_people_not_added';
                $lines[] = $texts->get($problem, ['email' => $person->email]);
            }
        }

        return $lines;
    }
}
