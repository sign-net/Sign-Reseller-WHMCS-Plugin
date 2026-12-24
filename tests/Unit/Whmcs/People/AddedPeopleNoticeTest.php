<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\People;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\ResellerApi\Model\AddedPeople;
use SignNet\ResellerApi\Model\AddedPerson;
use SignNet\Whmcs\People\AddedPeopleNotice;
use SignNet\Whmcs\Support\Texts;

final class AddedPeopleNoticeTest extends TestCase
{
    #[Test]
    public function itNamesTheOnlyPersonOfAnOutcomeAndCountsSeveral(): void
    {
        $added = new AddedPeople([
            self::person('ada@example.com', AddedPerson::CREATED),
            self::person('bo@example.com', AddedPerson::ALREADY_SEATED),
            self::person('cy@example.com', AddedPerson::CREATED),
            self::person('dee@example.com', AddedPerson::RESTORED),
        ]);

        self::assertSame([
            '2 people were added, and are each sent an email with a link to set a password.',
            'dee@example.com is back on the portal, under the name they had there before. They are not sent an email: '
                . 'if they have no password yet, email them a link to set one.',
            'bo@example.com is on the portal already.',
        ], AddedPeopleNotice::done($added, new Texts()));
        self::assertSame([], AddedPeopleNotice::notDone($added, new Texts()));
    }

    #[Test]
    #[DataProvider('outcomes')]
    public function everyOutcomeNamesOnePersonAndCountsSeveral(string $outcome): void
    {
        $ada = self::person('ada@example.com', $outcome);
        $one = AddedPeopleNotice::done(new AddedPeople([$ada]), new Texts());
        $two = AddedPeopleNotice::done(
            new AddedPeople([$ada, self::person('bo@example.com', $outcome)]),
            new Texts(),
        );

        self::assertCount(1, $one);
        self::assertStringStartsWith('ada@example.com', $one[0]);
        self::assertCount(1, $two);
        self::assertStringStartsWith('2 people ', $two[0]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function outcomes(): iterable
    {
        yield 'added' => [AddedPerson::CREATED];
        yield 'promoted' => [AddedPerson::PROMOTED];
        yield 'restored' => [AddedPerson::RESTORED];
        yield 'made an administrator' => [AddedPerson::MADE_ADMIN];
        yield 'already there' => [AddedPerson::ALREADY_SEATED];
    }

    #[Test]
    public function itSaysWhoIsAnAdministratorNow(): void
    {
        $added = new AddedPeople([
            self::person('ada@example.com', AddedPerson::CREATED, isAdmin: true),
            self::person('bo@example.com', AddedPerson::CREATED),
            self::person('cy@example.com', AddedPerson::MADE_ADMIN, isAdmin: true),
            self::person('dee@example.com', AddedPerson::ALREADY_SEATED, isAdmin: true),
            self::person('eli@example.com', null, AddedPerson::INVALID_NAME, isAdmin: true),
        ]);

        self::assertSame([
            '2 people were added, and are each sent an email with a link to set a password.',
            'cy@example.com was on the portal already, and is now one of its administrators.',
            'dee@example.com is on the portal already.',
            'ada@example.com is one of the portal\'s administrators.',
        ], AddedPeopleNotice::done($added, new Texts()));
    }

    #[Test]
    public function itSaysWhyEachPersonCouldNotBeAdded(): void
    {
        $added = new AddedPeople([
            self::person('ada at example.com', null, AddedPerson::INVALID_EMAIL),
            self::person('bo@example.com', null, AddedPerson::INVALID_NAME),
            self::person('bo@example.com', null, AddedPerson::DUPLICATE_EMAIL),
            self::person('cy@example.com', null, 'SOMETHING_NEW'),
        ]);

        self::assertSame([], AddedPeopleNotice::done($added, new Texts()));
        self::assertSame([
            'ada at example.com is not an email address.',
            'bo@example.com needs a first and a last name, each of at most 50 characters.',
            'bo@example.com was listed more than once.',
            'cy@example.com could not be added.',
        ], AddedPeopleNotice::notDone($added, new Texts()));
    }

    private static function person(
        string $email,
        ?string $outcome,
        ?string $problem = null,
        bool $isAdmin = false,
    ): AddedPerson {
        return new AddedPerson($email, $outcome, $problem, $isAdmin, $outcome === AddedPerson::CREATED);
    }
}
