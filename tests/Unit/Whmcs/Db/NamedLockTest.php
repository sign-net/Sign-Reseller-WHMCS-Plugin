<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Db;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\Tests\Support\FakeMysqlConnection;
use SignNet\Whmcs\Db\NamedLock;

final class NamedLockTest extends TestCase
{
    private const LOCK = 'provision:101';

    /** @var \ArrayObject<string, FakeMysqlConnection> The locks held on the database server. */
    private \ArrayObject $heldLocks;

    protected function setUp(): void
    {
        parent::setUp();
        $this->heldLocks = new \ArrayObject();
    }

    #[Test]
    public function aSecondRequestDoesNotRunWhileTheFirstHoldsTheLock(): void
    {
        self::assertSame([null], $this->whileOneRequestHoldsTheLock('whmcs', 'whmcs'));
        self::assertSame('ran', $this->takeTheLock('whmcs'), 'It is let go when the first is done.');
    }

    #[Test]
    public function aConnectionThatCallsItselfMariaDbTakesTheLockToo(): void
    {
        FakeMysqlConnection::open('whmcs', $this->heldLocks, 'mariadb');

        self::assertSame(1, NamedLock::run(self::LOCK, 5, [$this->heldLocks, 'count']));
    }

    #[Test]
    public function anotherWhmcsOnTheSameDatabaseServerIsNotHeldUp(): void
    {
        self::assertSame(['ran'], $this->whileOneRequestHoldsTheLock('whmcs_live', 'whmcs_staging'));
    }

    #[Test]
    public function theLockIsLetGoWhenItsWorkFails(): void
    {
        FakeMysqlConnection::open('whmcs', $this->heldLocks);
        try {
            NamedLock::run(self::LOCK, 5, static fn (): string => throw new \RuntimeException('Out of memory'));
            self::fail('Expected the failure to be passed on.');
        } catch (\RuntimeException) {
            self::assertSame('ran', $this->takeTheLock('whmcs'));
        }
    }

    #[Test]
    public function itsNameFitsMysql(): void
    {
        FakeMysqlConnection::open(str_repeat('w', 64), $this->heldLocks);

        $held = NamedLock::run('token:' . str_repeat('f', 64), 5, $this->heldLocks->getArrayCopy(...));

        self::assertCount(1, (array) $held);
        self::assertLessThanOrEqual(64, strlen((string) array_key_first((array) $held)));
    }

    /**
     * @return array{string|null} What a request of $otherDatabase's WHMCS gets while one of $database's
     *     holds the lock.
     */
    private function whileOneRequestHoldsTheLock(string $database, string $otherDatabase): array
    {
        FakeMysqlConnection::open($database, $this->heldLocks);
        $result = NamedLock::run(self::LOCK, 5, fn (): array => [$this->takeTheLock($otherDatabase)]);
        self::assertIsArray($result);

        return $result;
    }

    private function takeTheLock(string $database): ?string
    {
        FakeMysqlConnection::open($database, $this->heldLocks);

        return NamedLock::run(self::LOCK, 5, static fn (): string => 'ran');
    }
}
