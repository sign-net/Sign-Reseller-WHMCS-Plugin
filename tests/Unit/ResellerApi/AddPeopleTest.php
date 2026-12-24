<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\ResellerApi;

use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Exception\ConflictException;
use SignNet\ResellerApi\Exception\ErrorCode;
use SignNet\ResellerApi\Http\Request;
use SignNet\ResellerApi\Model\AddedPerson;
use SignNet\ResellerApi\Model\NewPerson;
use SignNet\ResellerApi\ResellerClient;

final class AddPeopleTest extends ClientTestCase
{
    private const HOST = 'sign.acme.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->storeUsableToken();
    }

    #[Test]
    public function itAddsPeopleByThePortalsAddress(): void
    {
        $this->transport->queueData(ApiFixtures::addedPeople([
            'bo@acme.test' => 'created',
            'cy@acme.test' => 'made_admin',
            'not an address' => 'INVALID_EMAIL',
        ]));

        $added = $this->client->addPeople(self::HOST, [
            new NewPerson('bo@acme.test', 'Bo', 'Chan'),
            new NewPerson('cy@acme.test', isAdmin: true),
            new NewPerson('not an address'),
        ]);

        $request = $this->transport->lastRequest();
        self::assertSame('/console/users/import', $request->target());
        self::assertSame([
            'domain' => self::HOST,
            'people' => [
                ['email' => 'bo@acme.test', 'firstName' => 'Bo', 'lastName' => 'Chan', 'isAdmin' => false],
                ['email' => 'cy@acme.test', 'firstName' => '', 'lastName' => '', 'isAdmin' => true],
                ['email' => 'not an address', 'firstName' => '', 'lastName' => '', 'isAdmin' => false],
            ],
        ], self::sent($request));
        [$bo, $cy, $nobody] = $added->people;
        self::assertSame([AddedPerson::CREATED, null, true], [$bo->outcome, $bo->problem, $bo->isEmailed]);
        self::assertSame([AddedPerson::MADE_ADMIN, true], [$cy->outcome, $cy->isAdmin]);
        self::assertSame([null, AddedPerson::INVALID_EMAIL], [$nobody->outcome, $nobody->problem]);
    }

    #[Test]
    public function itReportsThatTheSeatsDoNotSuffice(): void
    {
        $this->transport->queueError(400, 'SEAT_QUOTA_REACHED');

        try {
            $this->client->addPeople(self::HOST, [new NewPerson('bo@acme.test', 'Bo', 'Chan')]);
            self::fail('The refusal was not thrown.');
        } catch (ConflictException $exception) {
            self::assertSame(ErrorCode::SEAT_QUOTA_REACHED, $exception->errorCode);
        }
    }

    #[Test]
    public function itSendsNothingForNobodyOrTooMany(): void
    {
        $tooMany = array_fill(0, ResellerClient::MAX_PEOPLE + 1, new NewPerson('bo@acme.test'));
        foreach ([[], $tooMany] as $people) {
            try {
                $this->client->addPeople(self::HOST, $people);
                self::fail('The list was accepted.');
            } catch (\InvalidArgumentException $exception) {
                self::assertSame('List between 1 and 500 people.', $exception->getMessage());
            }
        }

        self::assertSame([], $this->transport->requests());
    }

    /**
     * @return array<mixed>
     */
    private static function sent(Request $request): array
    {
        $body = json_decode((string) $request->body, true);
        self::assertIsArray($body);

        return $body;
    }
}
