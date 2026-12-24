<?php

declare(strict_types=1);

namespace SignNet\Whmcs\People;

use SignNet\ResellerApi\Model\NewPerson;

/**
 * A pasted list of people, one on each line: a first name, a last name and an email address, separated by commas,
 * semicolons or, as when copied from a spreadsheet, tabs. The address may also come first. Arabic, Chinese and Japanese
 * have commas of their own, which their keyboards type.
 */
final class PastedPeople
{
    private const FIELDS_ON_A_LINE = 3;
    private const AS_COMMAS = [
        ';' => ',',
        "\t" => ',',
        '،' => ',',
        '؛' => ',',
        '、' => ',',
        '，' => ',',
        '；' => ',',
    ];

    /**
     * What Sign.net takes for an address: one @, a dot somewhere after it, and nothing that separates, quotes or
     * groups several.
     */
    private const ADDRESS = '/^[^\s\p{Cc}@<>()[\]\\\\,;:"]+@(?=.+\..)[^\s\p{Cc}@<>()[\]\\\\,;:"]+$/Du';
    private const NAME = '/^\P{Cc}{1,50}$/Du';

    /**
     * @param list<NewPerson> $people
     * @param list<string> $unreadable The lines that do not hold a name and an address.
     */
    private function __construct(public readonly array $people, public readonly array $unreadable)
    {
    }

    public static function parse(string $text): self
    {
        $people = [];
        $unreadable = [];
        foreach (explode("\n", $text) as $line) {
            $line = self::trimmed($line);
            if ($line === '') {
                continue;
            }
            $person = self::person($line);
            if ($person === null) {
                $unreadable[] = $line;
            } else {
                $people[] = $person;
            }
        }

        return new self($people, $unreadable);
    }

    /**
     * @param list<NewPerson> $people As parse() read them.
     *
     * @return string The list as parse() reads it again.
     */
    public static function write(array $people): string
    {
        return implode("\n", array_map(
            // The address first: only there may a name hold an @ and still be read as one.
            static fn (NewPerson $person): string => $person->email . ', ' . $person->firstName . ', '
                . $person->lastName,
            $people,
        ));
    }

    private static function person(string $line): ?NewPerson
    {
        $fields = array_map([self::class, 'trimmed'], explode(',', strtr($line, self::AS_COMMAS)));
        if (count($fields) !== self::FIELDS_ON_A_LINE || in_array('', $fields, true)) {
            return null;
        }
        if (preg_match(self::ADDRESS, $fields[0]) === 1) {
            [$email, $firstName, $lastName] = $fields;
        } else {
            [$firstName, $lastName, $email] = $fields;
        }

        $isPerson = preg_match(self::ADDRESS, $email) === 1
            && preg_match(self::NAME, $firstName) === 1
            && preg_match(self::NAME, $lastName) === 1;

        return $isPerson ? new NewPerson($email, $firstName, $lastName) : null;
    }

    /**
     * Without the no-break spaces of a web page or a spreadsheet either, which trim() leaves.
     */
    private static function trimmed(string $text): string
    {
        return preg_replace('/^\s+|\s+$/Du', '', $text) ?? $text;
    }
}
