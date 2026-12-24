<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Db;

use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Auth\AccessToken;
use SignNet\ResellerApi\Exception\TransportException;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Tests\Support\FakeMysqlConnection;
use SignNet\Whmcs\Db\DbTokenStore;
use SignNet\Whmcs\Db\Schema;
use WHMCS\Database\Capsule;

final class DbTokenStoreTest extends DatabaseTestCase
{
    private const FINGERPRINT = 'f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0';

    #[Test]
    public function itKeepsATokenBetweenStoresAndNeverStoresItInPlainText(): void
    {
        (new DbTokenStore())->put(self::FINGERPRINT, new AccessToken('tok-secret', ['reseller:read'], 2_000_000_000));

        $token = (new DbTokenStore())->get(self::FINGERPRINT);

        self::assertNotNull($token);
        self::assertSame('tok-secret', $token->token);
        self::assertSame(['reseller:read'], $token->scopes);
        self::assertSame(2_000_000_000, $token->expiresAt);
        $stored = Capsule::table(Schema::TOKENS)->where('fingerprint', self::FINGERPRINT)->value('access_token');
        self::assertStringNotContainsString('tok-secret', (string) $stored);
    }

    #[Test]
    public function itKeepsWhatWasLearntOfTheConsoleWithTheToken(): void
    {
        $store = new DbTokenStore();
        $token = new AccessToken('tok', [], 2_000_000_000);

        $store->put(self::FINGERPRINT, $token->withConsole('reseller.sign.test', 'sign.test', 'https://up.sign.test'));
        $learnt = (new DbTokenStore())->get(self::FINGERPRINT);
        $store->put(self::FINGERPRINT, new AccessToken('tok-2', [], 2_000_000_000));
        $replaced = (new DbTokenStore())->get(self::FINGERPRINT);

        self::assertSame(
            ['reseller.sign.test', 'sign.test', 'https://up.sign.test'],
            [$learnt?->slug, $learnt?->baseHost, $learnt?->uploadUrl],
        );
        self::assertSame([null, null, null], [$replaced?->slug, $replaced?->baseHost, $replaced?->uploadUrl]);
    }

    #[Test]
    public function itNamesEachBaseHostItsTokensWereLearntWithOnce(): void
    {
        $store = new DbTokenStore();
        self::assertSame([], $store->baseHosts());

        $store->put('key-1', new AccessToken('tok', [], 2_000_000_000, 'reseller.sign.test', 'sign.test'));
        $store->put('key-2', new AccessToken('tok', [], 2_000_000_000, 'other.sign.test', 'sign.test'));
        $store->put('key-3', new AccessToken('tok', [], 2_000_000_000));
        $store->put('key-4', new AccessToken('tok', [], 2_000_000_000, 'reseller.stage.test', 'stage.test'));

        self::assertSame(['sign.test', 'stage.test'], $store->baseHosts());
    }

    #[Test]
    public function itForgetsAClearedToken(): void
    {
        $store = new DbTokenStore();
        $store->put(
            self::FINGERPRINT,
            new AccessToken('tok-secret', [], 2_000_000_000, 'reseller.sign.test', 'sign.test', 'https://up.sign.test'),
        );

        $store->clear(self::FINGERPRINT);

        self::assertNull($store->get(self::FINGERPRINT));
        $row = (array) Capsule::table(Schema::TOKENS)->where('fingerprint', self::FINGERPRINT)->first();
        self::assertSame([null, null], [$row['slug'], $row['upload_url']]);
        self::assertSame([], $store->baseHosts());
    }

    #[Test]
    public function itRemembersABlockUntilATokenIsStored(): void
    {
        $store = new DbTokenStore();
        $store->block(self::FINGERPRINT, 1_900_000_000, 'invalid_client');

        self::assertSame(1_900_000_000, $store->blockedUntil(self::FINGERPRINT));
        self::assertSame('invalid_client', $store->blockReason(self::FINGERPRINT));

        $store->put(self::FINGERPRINT, new AccessToken('tok', [], 2_000_000_000));

        self::assertNull($store->blockedUntil(self::FINGERPRINT));
        self::assertNull($store->blockReason(self::FINGERPRINT));
    }

    /**
     * Requests that use different keys take different locks, and any of them may meet the limit for the whole address.
     */
    #[Test]
    public function twoRequestsMayBlockAnAddressAtTheSameMoment(): void
    {
        $store = new DbTokenStore();
        $isFirst = true;
        Capsule::connection()->beforeExecuting(static function (string $query) use ($store, &$isFirst): void {
            if ($isFirst && str_starts_with($query, 'insert')) {
                $isFirst = false;
                $store->block(self::FINGERPRINT, 1_900_000_000, 'rate_limited');
            }
        });

        $store->block(self::FINGERPRINT, 1_900_000_001, 'rate_limited');

        self::assertFalse($isFirst, 'The other request got in between.');
        self::assertSame(1_900_000_000, $store->blockedUntil(self::FINGERPRINT));
    }

    #[Test]
    public function itRunsWorkUnderItsLockAndReturnsTheResult(): void
    {
        self::assertSame('done', (new DbTokenStore())->withLock(self::FINGERPRINT, static fn (): string => 'done'));
    }

    #[Test]
    public function itWaitsForAnotherRequestAsLongAsItIsTold(): void
    {
        $server = FakeMysqlConnection::open('whmcs', new \ArrayObject());

        (new DbTokenStore(5))->withLock(self::FINGERPRINT, static fn (): bool => true);

        self::assertSame([5], $server->lockWaits);
    }

    #[Test]
    public function aCallThatWaitedInVainForAnotherRequestsTokenNeverLeft(): void
    {
        $store = new DbTokenStore();
        /** @var \ArrayObject<string, FakeMysqlConnection> $heldLocks */
        $heldLocks = new \ArrayObject();
        FakeMysqlConnection::open('whmcs', $heldLocks);

        $failure = $store->withLock(self::FINGERPRINT, static function () use ($store, $heldLocks): ?\Throwable {
            FakeMysqlConnection::open('whmcs', $heldLocks);
            try {
                $store->withLock(self::FINGERPRINT, static fn (): string => 'ran without the lock');
            } catch (\Throwable $exception) {
                return $exception;
            }

            return null;
        });

        self::assertInstanceOf(TransportException::class, $failure);
        self::assertFalse($failure->requestSent);
    }
}
