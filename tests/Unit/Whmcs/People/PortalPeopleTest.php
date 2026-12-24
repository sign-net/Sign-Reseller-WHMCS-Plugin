<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\People;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\NotFoundException;
use SignNet\ResellerApi\Exception\ServerException;
use SignNet\ResellerApi\Http\Response;
use SignNet\ResellerApi\Model\AddedPerson;
use SignNet\ResellerApi\Model\NewPerson;
use SignNet\ResellerApi\Model\PortalUser;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\People\PeopleException;
use SignNet\Whmcs\People\PortalPeople;
use SignNet\Whmcs\Support\ErrorText;

final class PortalPeopleTest extends ModuleTestCase
{
    private const MEMBERS_CALL = 'GET ' . R::LABEL . '/members';

    private PortalPeople $people;

    protected function setUp(): void
    {
        parent::setUp();
        $client = ClientFactory::fromParams($this->params());
        $this->people = new PortalPeople($client, $client, R::TENANT_ID, R::HOST);
    }

    #[Test]
    public function itReadsTheListOnceAMinute(): void
    {
        $this->queueToken();
        $this->queueMembers('ada@acme.test', 'bo@acme.test');

        $first = $this->people->all();
        $again = $this->people->all();

        self::assertSame(['ada@acme.test', 'bo@acme.test'], self::addresses($first));
        self::assertEquals($first, $again);
        self::assertSame([...self::FIRST_CALLS, self::MEMBERS_CALL], $this->calls());
    }

    #[Test]
    public function aFailedReadIsNotRepeatedAtOnce(): void
    {
        $this->queueToken();
        $this->transport->queue(new Response(429, ['retry-after' => '60'], '{"error":"Too many requests"}'));

        $messages = [];
        for ($visit = 1; $visit <= 3; $visit++) {
            try {
                $this->people->all();
            } catch (ApiException $exception) {
                $messages[] = strtok(ErrorText::describe($exception), ';');
            }
        }

        self::assertSame(array_fill(0, 3, 'Sign.net is rate limiting these requests'), $messages);
        self::assertSame([...self::FIRST_CALLS, self::MEMBERS_CALL], $this->calls());
    }

    #[Test]
    public function itAddsPeopleWhoFitInTheSeats(): void
    {
        $this->queueToken();
        $this->queueMembers('ada@acme.test', 'bo@acme.test');
        $this->transport->queueData(ApiFixtures::addedPeople([
            'BO@acme.test' => 'already_seated',
            'cy@acme.test' => 'created',
        ]));

        // Bo has a seat already and Cy is listed twice, so only one more seat is needed.
        $added = $this->people->add([
            new NewPerson('BO@acme.test', 'Bo', 'Chan'),
            new NewPerson('cy@acme.test', 'Cy', 'Ong'),
            new NewPerson('CY@acme.test', 'Cy', 'Ong'),
        ], 3);

        self::assertSame(AddedPerson::CREATED, $added->people[1]->outcome);
        self::assertSame([...self::FIRST_CALLS, self::MEMBERS_CALL, R::ADD_PEOPLE_CALL], $this->calls());
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function tooFewSeats(): iterable
    {
        $noneFree = 'The package has no seats free, so nobody was added. Add seats to it, or remove someone first.';
        yield 'none free' => [2, $noneFree];
        yield 'more taken than the package has' => [1, $noneFree];
        yield 'one free' => [3, 'These people need 2 seats and the package has 1 free, so nobody was added. Add seats '
            . 'to it, or list fewer people.'];
    }

    #[Test]
    #[DataProvider('tooFewSeats')]
    public function itAddsNobodyWhenTheSeatsDoNotSuffice(int $seats, string $message): void
    {
        $this->queueToken();
        $this->queueMembers('ada@acme.test', 'bo@acme.test');
        $people = [new NewPerson('cy@acme.test', 'Cy', 'Ong'), new NewPerson('di@acme.test', 'Di', 'Yu')];

        try {
            $this->people->add($people, $seats);
            self::fail('The people were added.');
        } catch (PeopleException $exception) {
            self::assertSame($message, $exception->getMessage());
        }

        self::assertSame([...self::FIRST_CALLS, self::MEMBERS_CALL], $this->calls());
    }

    #[Test]
    public function itLeavesTheSeatsToSignNetWhenThereIsNoLimit(): void
    {
        $this->queueAccessToken();
        $this->transport->queueData(ApiFixtures::addedPeople(['cy@acme.test' => 'created']));

        $this->people->add([new NewPerson('cy@acme.test', 'Cy', 'Ong')], null);

        self::assertSame([R::TOKEN_CALL, R::ADD_PEOPLE_CALL], $this->calls());
    }

    #[Test]
    public function itReadsTheListAgainAfterAChangeWhateverCameOfIt(): void
    {
        $this->queueToken();
        $this->queueMembers('ada@acme.test');
        $this->transport->queueData(['status' => 'removed']);
        $this->queueMembers();
        $this->transport->queueError(500, 'INTERNAL');
        $this->queueMembers('ada@acme.test');

        $this->people->all();
        $this->people->remove('u-1');
        self::assertSame([], $this->people->all());
        try {
            $this->people->add([new NewPerson('ada@acme.test', 'Ada', 'Lovelace')], null);
            self::fail('The failure was not reported.');
        } catch (ServerException) {
            self::assertSame(['ada@acme.test'], self::addresses($this->people->all()));
        }
    }

    #[Test]
    public function itSendsAnotherSetPasswordEmail(): void
    {
        $this->queueToken();
        $this->transport->queueData(['status' => 'sent']);

        $this->people->invite('u-1');

        self::assertSame([...self::FIRST_CALLS, 'POST ' . R::LABEL . '/users/u-1/invite'], $this->calls());
    }

    #[Test]
    public function someoneRemovedElsewhereLeavesTheListOnceSignNetSaysSo(): void
    {
        $this->queueToken();
        $this->queueMembers('ada@acme.test', 'bo@acme.test');
        $this->transport->queueError(404, 'USER_NOT_FOUND');
        $this->queueMembers('ada@acme.test');

        $this->people->all();
        try {
            $this->people->invite('id-bo@acme.test');
            self::fail('The refusal was not reported.');
        } catch (NotFoundException) {
            self::assertSame(['ada@acme.test'], self::addresses($this->people->all()));
        }
    }

    private function queueMembers(string ...$addresses): void
    {
        $this->transport->queueData(['members' => array_map(
            static fn (string $email): array => ApiFixtures::user(['id' => 'id-' . $email, 'email' => $email]),
            array_values($addresses),
        )]);
    }

    /**
     * @param list<PortalUser> $people
     *
     * @return list<string>
     */
    private static function addresses(array $people): array
    {
        return array_map(static fn (PortalUser $person): string => $person->email, $people);
    }
}
