<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Db;

use Illuminate\Database\QueryException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Auth\AccessToken;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Tests\Support\VersionOneTables;
use SignNet\Whmcs\Db\DbTokenStore;
use SignNet\Whmcs\Db\OrphanedLinkException;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use WHMCS\Database\Capsule;

final class SchemaTest extends DatabaseTestCase
{
    private const FINGERPRINT = 'f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0';

    #[Test]
    public function itAddsTheConsoleToATokenTableFromVersionOneAndKeepsItsToken(): void
    {
        VersionOneTables::createTokenTable();
        Capsule::table(Schema::TOKENS)->insert([
            'fingerprint' => self::FINGERPRINT,
            'access_token' => encrypt('tok-secret'),
            'scopes' => '["reseller:read"]',
            'expires_at' => 2_000_000_000,
            'updated_at' => 1_900_000_000,
        ]);

        Schema::install();
        Schema::install();

        self::assertTrue(Capsule::schema()->hasColumn(Schema::TOKENS, 'slug'));
        self::assertTrue(Capsule::schema()->hasColumn(Schema::TOKENS, 'base_host'));
        self::assertTrue(Capsule::schema()->hasColumn(Schema::TOKENS, 'upload_url'));
        $token = (new DbTokenStore())->get(self::FINGERPRINT);
        self::assertSame(['tok-secret', null], [$token?->token, $token?->slug]);
        (new DbTokenStore())->put(
            self::FINGERPRINT,
            new AccessToken('tok', [], 2_000_000_000, 'reseller.sign.test', 'sign.test'),
        );
        $learnt = (new DbTokenStore())->get(self::FINGERPRINT);
        self::assertSame(['reseller.sign.test', 'sign.test'], [$learnt?->slug, $learnt?->baseHost]);
    }

    #[Test]
    public function itRecordsWhichLinksOfAnEarlierVersionHoldASuspensionWhmcsDidNotMake(): void
    {
        VersionOneTables::createServiceTable();
        Capsule::table('tblhosting')->insert([
            ['id' => 201, 'domainstatus' => 'Suspended'],
            ['id' => 202, 'domainstatus' => 'Active'],
            ['id' => 203, 'domainstatus' => 'Active'],
        ]);
        Capsule::table(Schema::SERVICES)->insert([
            VersionOneTables::serviceRow(201, ServiceLink::STATE_SUSPENDED),
            VersionOneTables::serviceRow(202, ServiceLink::STATE_SUSPENDED),
            VersionOneTables::serviceRow(203, ServiceLink::STATE_ACTIVE),
        ]);

        Schema::install();
        Schema::install();

        self::assertTrue(Capsule::schema()->hasColumn(Schema::SERVICES, 'suspend_attempt_at'));
        self::assertTrue(Capsule::schema()->hasColumn(Schema::SERVICES, 'whmcs_suspended_at'));
        self::assertTrue(Capsule::schema()->hasColumn(Schema::SERVICES, 'held_excess'));
        self::assertTrue(Capsule::schema()->hasColumn(Schema::SERVICES, 'deletion_allowed_at'));
        self::assertTrue(Capsule::schema()->hasColumn(Schema::SERVICES, 'owner_not_emailed_at'));
        self::assertTrue(Capsule::schema()->hasColumn(Schema::SERVICES, 'last_attempt_at'));
        $links = new ServiceRepository();
        self::assertNull($links->find(201)?->suspendedOutsideAt, 'WHMCS suspended the service too.');
        self::assertNotNull($links->find(202)?->suspendedOutsideAt);
        self::assertNull($links->find(203)?->suspendedOutsideAt);
    }

    #[Test]
    public function itTakesAnEarlierLinksPortalToHaveBeenDeletedWhenTheLinkWasLastSaved(): void
    {
        VersionOneTables::createServiceTable();
        Capsule::table(Schema::SERVICES)->insert([
            ['updated_at' => 1_750_000_000] + VersionOneTables::serviceRow(401, ServiceLink::STATE_TERMINATED),
            ['updated_at' => 1_750_000_000] + VersionOneTables::serviceRow(402, ServiceLink::STATE_ACTIVE),
            ['updated_at' => 1_750_000_000] + VersionOneTables::serviceRow(403, ServiceLink::STATE_PENDING),
            ['tenant_id' => null] + VersionOneTables::serviceRow(404, ServiceLink::STATE_PENDING),
        ]);

        Schema::install();
        Schema::install();

        $links = new ServiceRepository();
        self::assertSame(1_750_000_000, $links->find(401)?->portalDeletedAt);
        self::assertNull($links->find(402)?->portalDeletedAt);
        self::assertSame(1_750_000_000, $links->find(403)?->portalDeletedAt, 'Left on it by a Create that failed.');
        self::assertNull($links->find(404)?->portalDeletedAt);
    }

    #[Test]
    public function itRecordsTheOrderOfEachEarlierLinksServiceAndNoneForADeletedService(): void
    {
        VersionOneTables::createServiceTable();
        Capsule::table('tblhosting')->insert([
            ['id' => 301, 'orderid' => 77, 'domainstatus' => 'Active'],
            ['id' => 303, 'orderid' => 0, 'domainstatus' => 'Active'],
            ['id' => 304, 'orderid' => null, 'domainstatus' => 'Active'],
        ]);
        Capsule::table(Schema::SERVICES)->insert([
            VersionOneTables::serviceRow(301, ServiceLink::STATE_ACTIVE),
            VersionOneTables::serviceRow(302, ServiceLink::STATE_ACTIVE),
            VersionOneTables::serviceRow(303, ServiceLink::STATE_ACTIVE),
            VersionOneTables::serviceRow(304, ServiceLink::STATE_ACTIVE),
        ]);

        Schema::install();
        Capsule::table('tblhosting')->insert(['id' => 302, 'orderid' => 88, 'domainstatus' => 'Pending']);
        Schema::install();

        $links = new ServiceRepository();
        self::assertSame(
            [77, ServiceLink::ORDER_OF_DELETED_SERVICE, 0, 0],
            array_map(static fn (int $id): ?int => $links->find($id)?->orderId, [301, 302, 303, 304]),
        );
        self::assertSame([77, 0], [$links->forService(301)?->orderId, $links->forService(304)?->orderId]);
        $this->expectException(OrphanedLinkException::class);
        $links->forService(302);
    }

    #[Test]
    public function itTakesAnEarlierLinkToBeItsServicesAndTheNextSaveRecordsTheDayThatWasRegistered(): void
    {
        VersionOneTables::createServiceTable();
        Capsule::table('tblhosting')->insert(['id' => 303, 'orderid' => 0, 'regdate' => '2026-01-15']);
        Capsule::table(Schema::SERVICES)->insert(VersionOneTables::serviceRow(303, ServiceLink::STATE_ACTIVE));

        Schema::install();
        Schema::install();

        $links = new ServiceRepository();
        self::assertNull($links->find(303)?->registeredOn);
        $links->save($links->forService(303) ?? self::fail('The link is its service\'s.'));
        self::assertSame('2026-01-15', $links->find(303)?->registeredOn);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function whatAnotherRequestCreatesFirst(): iterable
    {
        yield 'the service table' => ['create table "' . Schema::SERVICES . '"'];
        yield 'the token table' => ['create table "' . Schema::TOKENS . '"'];
        yield 'the cache table' => ['create table "' . Schema::CACHE . '"'];
        yield 'a column of the service table' => ['alter table "' . Schema::SERVICES . '" add column "registered_on"'];
    }

    /**
     * @param string $statement How the statement begins that another request runs just before this one does.
     */
    #[Test]
    #[DataProvider('whatAnotherRequestCreatesFirst')]
    public function twoRequestsMayFindTheSamePartMissing(string $statement): void
    {
        VersionOneTables::createServiceTable();
        if (str_starts_with($statement, 'create')) {
            array_map(Capsule::schema()->drop(...), [Schema::SERVICES, Schema::TOKENS, Schema::CACHE]);
        }
        $wasFirst = false;
        Capsule::connection()->beforeExecuting(static function (string $query) use ($statement, &$wasFirst): void {
            if (!$wasFirst && str_starts_with($query, $statement)) {
                $wasFirst = true;
                Schema::install();
            }
        });

        Schema::install();

        self::assertTrue($wasFirst);
        self::assertTrue(Capsule::schema()->hasColumn(Schema::SERVICES, 'registered_on'));
        self::assertTrue(Capsule::schema()->hasTable(Schema::TOKENS) && Capsule::schema()->hasTable(Schema::CACHE));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function whatTheDatabaseMayRefuse(): iterable
    {
        yield 'a table' => ['create table', 'CREATE command denied'];
        yield 'a key of a table it just created' => ['create unique index', 'ALTER command denied'];
    }

    /**
     * @param string $statement How the refused statement begins.
     */
    #[Test]
    #[DataProvider('whatTheDatabaseMayRefuse')]
    public function aTableThatCannotBeMadeInFullIsReported(string $statement, string $refusal): void
    {
        Capsule::schema()->drop(Schema::SERVICES);
        Capsule::connection()->beforeExecuting(static function (string $query) use ($statement, $refusal): void {
            if (str_starts_with($query, $statement)) {
                throw new QueryException('default', $query, [], new \PDOException($refusal));
            }
        });

        $this->expectExceptionMessage($refusal);

        Schema::install();
    }
}
