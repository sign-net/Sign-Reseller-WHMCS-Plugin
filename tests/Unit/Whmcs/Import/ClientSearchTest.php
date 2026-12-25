<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Import;

use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Tests\Support\FakeClients;
use SignNet\Tests\Support\WhmcsCatalogueSchema;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Whmcs\Import\ClientSearch;
use SignNet\Whmcs\Import\ImportException;
use SignNet\Whmcs\Import\WhmcsClient;
use WHMCS\Database\Capsule;

final class ClientSearchTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        WhmcsCatalogueSchema::create();
        WhmcsCatalogueSchema::insertCurrency('SGD', true);
        FakeClients::install();
        Capsule::table('tblclients')->insert([
            ['firstname' => 'Pat', 'lastname' => 'O&#039;Hara', 'companyname' => 'O&#039;Hara &amp; Sons'],
            ['firstname' => 'Olive', 'lastname' => 'O&#039;Hara', 'companyname' => ''],
        ]);
        Capsule::table('tblclients')->where('id', 2)->update(['status' => 'Closed']);
    }

    #[Test]
    public function itFindsNamesWhmcsKeepsEncoded(): void
    {
        $found = ClientSearch::startingWith('O\'Hara');

        self::assertSame(
            ['O\'Hara & Sons', 'Olive O\'Hara'],
            array_map(static fn (WhmcsClient $client): string => $client->name, $found['clients']),
        );
        self::assertSame(
            [false, true],
            array_map(static fn (WhmcsClient $client): bool => $client->isClosed(), $found['clients']),
        );
        self::assertFalse($found['hasMore']);
    }

    #[Test]
    public function itFindsNamesKeptAsTypedTooAndNoClientTwice(): void
    {
        Capsule::table('tblclients')->insert([
            ['firstname' => 'O\'Hara', 'lastname' => 'One', 'companyname' => ''],
            ['firstname' => 'O\'Hara', 'lastname' => 'O&#039;Hara', 'companyname' => ''],
        ]);

        $found = ClientSearch::startingWith('O\'Hara');

        self::assertSame(
            [3, 4, 1, 2],
            array_map(static fn (WhmcsClient $client): int => $client->id, $found['clients']),
        );
    }

    #[Test]
    public function aTextThatEncodingLeavesAsItIsIsLookedForOnce(): void
    {
        ClientSearch::startingWith('pat');

        self::assertSame(
            [['command' => 'GetClients', 'values' => ['search' => 'pat', 'limitnum' => 25]]],
            WhmcsFake::$apiCalls,
        );
    }

    #[Test]
    public function itSaysWhenThereAreMoreThanItShows(): void
    {
        Capsule::table('tblclients')->insert(array_fill(0, 26, ['firstname' => 'D\'Arcy', 'lastname' => 'Tan']));

        $found = ClientSearch::startingWith('D\'Arcy');

        self::assertCount(25, $found['clients']);
        self::assertTrue($found['hasMore'], 'Even when no name WHMCS keeps encoded matches.');
    }

    #[Test]
    public function aClientComesWithTheirCurrencyAndTheAddressesThatSignInForThem(): void
    {
        Capsule::table('tblclients')
            ->where('id', 1)
            ->update(['email' => 'Pat@ohara.test', 'defaultgateway' => 'stripe']);

        $client = ClientSearch::byId(1);

        self::assertSame([1, 'SGD', 'stripe'], [$client->currencyId, $client->currencyCode, $client->paymentMethod]);
        self::assertTrue($client->hasAddress('pat@OHARA.test'));
        self::assertTrue($client->hasAddress('helper@acme.test'));
        self::assertFalse($client->hasAddress('someone@else.test'));
    }

    #[Test]
    public function aClientsOwnAddressCountsEvenWhenNoUserSignsInWithIt(): void
    {
        $client = new WhmcsClient(1, 'Acme', 'Ada', 'L', 'ada@acme.test', 'Active', userEmails: ['bo@acme.test']);

        self::assertTrue($client->hasAddress('ADA@acme.test'));
    }

    #[Test]
    public function itPassesOnWhatWhmcsSaysOfAClientItDoesNotHave(): void
    {
        $this->expectExceptionObject(new ImportException('Client Not Found'));

        ClientSearch::byId(99);
    }
}
