<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\People;

use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Model\NewPerson;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\People\PeopleAnswer;
use SignNet\Whmcs\People\PeopleForm;
use SignNet\Whmcs\People\PortalPeople;
use SignNet\Whmcs\Support\Notice;

final class PeopleFormTest extends ModuleTestCase
{
    private const MEMBERS_CALL = 'GET ' . R::LABEL . '/members';
    private const ADA = ['do' => 'add', 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'email' => 'ada@acme.test'];

    #[Test]
    public function itAddsAPerson(): void
    {
        $this->queueAccessToken();
        $this->transport->queueData(ApiFixtures::addedPeople(['ada@acme.test' => 'created']));

        $answer = $this->submit(self::ADA + ['is_admin' => 'on']);

        self::assertEquals(new PeopleAnswer([Notice::done(
            'ada@acme.test was added, and is sent an email with a link to set a password.',
        )]), $answer);
        self::assertSame([[
            'email' => 'ada@acme.test',
            'firstName' => 'Ada',
            'lastName' => 'Lovelace',
            'isAdmin' => false,
        ]], $this->sentPeople(), 'Whoever fills in this form may not make administrators.');
        self::assertSame(
            [['message' => 'Sign.net: ada@acme.test added to the portal sign.acme.test (service #101).',
                'userId' => self::CLIENT_ID]],
            WhmcsFake::$activity,
        );
    }

    #[Test]
    public function itMakesAdministratorsWhereThatIsAllowed(): void
    {
        $this->queueAccessToken();
        $this->transport->queueData(ApiFixtures::addedPeople(['ada@acme.test' => 'created']));

        $this->submit(self::ADA + ['is_admin' => 'on'], mayAddAdministrators: true);

        self::assertTrue($this->sentPeople()[0]['isAdmin'] ?? null);
    }

    #[Test]
    public function theActivityLogTellsAdministratorsFromMembers(): void
    {
        $this->queueAccessToken();
        $new = ApiFixtures::addedPeople(['ada@acme.test' => 'created']);
        $new['results'][0]['isAdmin'] = true;
        $this->transport->queueData($new);
        $this->transport->queueData(ApiFixtures::addedPeople(['ada@acme.test' => 'made_admin']));

        $this->submit(self::ADA + ['is_admin' => 'on'], mayAddAdministrators: true);
        $this->submit(self::ADA + ['is_admin' => 'on'], mayAddAdministrators: true);

        self::assertSame([
            'Sign.net: ada@acme.test added as an administrator to the portal sign.acme.test (service #101).',
            'Sign.net: ada@acme.test made an administrator of the portal sign.acme.test (service #101).',
        ], WhmcsFake::activityMessages());
    }

    #[Test]
    public function itKeepsTheFormWhenThePersonCouldNotBeAdded(): void
    {
        $this->queueAccessToken();
        $this->transport->queueData(ApiFixtures::addedPeople(['ada@acme.test' => 'INVALID_EMAIL']));

        $answer = $this->submit(self::ADA);

        self::assertEquals([Notice::notDone('ada@acme.test is not an email address.')], $answer->notices);
        self::assertTrue($answer->keepsForm);
        self::assertSame([], WhmcsFake::$activity);
    }

    #[Test]
    public function itShowsAPastedListBeforeAddingAnyone(): void
    {
        $this->queueToken();
        $this->transport->queueData(['members' => [ApiFixtures::user(['email' => 'ada@acme.test'])]]);

        $answer = $this->submit(
            ['do' => 'check_list', 'list' => "Ada, Lovelace, ada@acme.test\nBo &amp; Co, Chan, bo@acme.test\nCy Ong"],
            seats: 2,
        );

        self::assertEquals([
            new NewPerson('ada@acme.test', 'Ada', 'Lovelace'),
            new NewPerson('bo@acme.test', 'Bo & Co', 'Chan'),
        ], $answer->toConfirm);
        self::assertEquals([Notice::partly(
            'These lines are left out. Each needs a first name, a last name, both at most 50 characters, and an email '
                . 'address:',
            'Cy Ong',
        )], $answer->notices);
        self::assertSame([...self::FIRST_CALLS, self::MEMBERS_CALL], $this->calls());
    }

    #[Test]
    public function itShowsOnlyTheFirstOfManyWrongLines(): void
    {
        $answer = $this->submit([
            'do' => 'check_list',
            'list' => "Ada, Lovelace, ada@acme.test\n" . implode("\n", array_fill(0, 12, 'Cy Ong')),
        ]);

        self::assertSame('and 2 more', $answer->notices[0]->lines[11] ?? null);
        self::assertCount(12, $answer->notices[0]->lines);
    }

    #[Test]
    public function itRefusesAListThatNeedsMoreSeatsThanAreFree(): void
    {
        $this->queueToken();
        $this->transport->queueData(['members' => [ApiFixtures::user()]]);

        $answer = $this->submit(['do' => 'check_list', 'list' => 'Ada, Lovelace, ada@acme.test'], seats: 1);

        self::assertEquals(new PeopleAnswer([Notice::notDone(
            'The package has no seats free, so nobody was added. Add seats to it, or remove someone first.',
        )], keepsForm: true), $answer);
    }

    #[Test]
    public function itAddsACheckedListAndSaysWhatBecameOfEveryone(): void
    {
        $this->queueAccessToken();
        $this->transport->queueData(ApiFixtures::addedPeople([
            'ada@acme.test' => 'created',
            'bo@acme.test' => 'created',
            'cy@acme.test' => 'already_seated',
            'di@acme.test' => 'INVALID_NAME',
        ]));

        $answer = $this->submit(['do' => 'add_list', 'list' => implode("\n", [
            'Ada, Lovelace, ada@acme.test',
            'Bo, Chan, bo@acme.test',
            'Cy, Ong, cy@acme.test',
            'Di, Yu, di@acme.test',
        ])]);

        self::assertEquals([
            Notice::done(
                '2 people were added, and are each sent an email with a link to set a password.',
                'cy@acme.test is on the portal already.',
            ),
            Notice::notDone('di@acme.test needs a first and a last name, each of at most 50 characters.'),
        ], $answer->notices);
        self::assertFalse($answer->keepsForm);
        self::assertSame(
            ['Sign.net: ada@acme.test, bo@acme.test added to the portal sign.acme.test (service #101).'],
            WhmcsFake::activityMessages(),
        );
    }

    #[Test]
    public function itWantsBetweenOneAndAHundredPeople(): void
    {
        $nobody = $this->submit(['do' => 'check_list', 'list' => 'Ada Lovelace']);
        $tooMany = $this->submit([
            'do' => 'add_list',
            'list' => str_repeat("Ada, Lovelace, ada@acme.test\n", 101),
        ]);

        self::assertEquals([Notice::notDone('List at least one person: a first name, a last name and an email address '
            . 'on each line, separated by commas.')], $nobody->notices);
        self::assertEquals([Notice::notDone('List at most 100 people at a time.')], $tooMany->notices);
        self::assertSame([], $this->transport->requests());
    }

    #[Test]
    public function itRemovesAPerson(): void
    {
        $this->queueToken();
        $this->transport->queueData(['members' => [ApiFixtures::user()]]);
        $this->transport->queueData(['status' => 'removed']);

        $answer = $this->submit(['do' => 'remove', 'user' => 'u-1']);

        self::assertEquals([Notice::done('member@acme.test was removed, and can no longer sign in. What they signed '
            . 'and sent stays on the portal.')], $answer->notices);
        self::assertSame(
            [...self::FIRST_CALLS, self::MEMBERS_CALL, 'DELETE ' . R::LABEL . '/users/u-1'],
            $this->calls(),
        );
        self::assertSame(
            ['Sign.net: member@acme.test removed from the portal sign.acme.test (service #101).'],
            WhmcsFake::activityMessages(),
        );
    }

    #[Test]
    public function itSendsThePasswordEmailAgain(): void
    {
        $this->queueToken();
        $this->transport->queueData(['members' => [ApiFixtures::user()]]);
        $this->transport->queueData(['status' => 'sent']);

        $answer = $this->submit(['do' => 'invite', 'user' => 'u-1']);

        self::assertEquals([Notice::done('member@acme.test is sent another email with a link to set a password. The '
            . 'link works for a day.')], $answer->notices);
        self::assertSame(
            ['Sign.net: set-password email sent again to member@acme.test of the portal sign.acme.test '
                . '(service #101).'],
            WhmcsFake::activityMessages(),
        );
    }

    #[Test]
    public function itChangesOnlyPeopleOnThePortal(): void
    {
        $this->queueToken();
        $this->transport->queueData(['members' => [ApiFixtures::user()]]);

        $answer = $this->submit(['do' => 'remove', 'user' => '../u-2']);

        self::assertEquals([Notice::notDone('That person is not on the portal any more.')], $answer->notices);
        self::assertSame([...self::FIRST_CALLS, self::MEMBERS_CALL], $this->calls());
    }

    /**
     * @param array<mixed> $form
     */
    private function submit(array $form, ?int $seats = null, bool $mayAddAdministrators = false): PeopleAnswer
    {
        $client = ClientFactory::fromParams($this->params());
        $people = new PortalPeople($client, $client, R::TENANT_ID, R::HOST);
        $link = new ServiceLink(self::SERVICE_ID, $this->serverId, R::TENANT_ID, R::HOST, 'Acme Sign');

        return (new PeopleForm($people, $link, $seats, $mayAddAdministrators, self::CLIENT_ID))->submit($form);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sentPeople(): array
    {
        $body = json_decode((string) $this->transport->lastRequest()->body, true);

        return is_array($body) && is_array($body['people'] ?? null) ? array_values($body['people']) : [];
    }
}
