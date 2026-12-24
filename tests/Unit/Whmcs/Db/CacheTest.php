<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Db;

use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Whmcs\Db\Cache;
use SignNet\Whmcs\Db\Schema;
use WHMCS\Database\Capsule;

final class CacheTest extends DatabaseTestCase
{
    private const KEY = 'dns-check:101';

    #[Test]
    public function aClaimIsGivenOnceUntilItEnds(): void
    {
        self::assertSame(1, $this->claimsGivenOfThree());
        self::assertSame(0, $this->claimsGivenOfThree());

        Capsule::table(Schema::CACHE)->update(['expires_at' => time() - 1]);

        self::assertSame(1, $this->claimsGivenOfThree());
    }

    #[Test]
    public function aClaimThatEndedIsReplacedInOneStatement(): void
    {
        Cache::claim(self::KEY, -1);
        $statements = [];
        Capsule::connection()->beforeExecuting(static function (string $query) use (&$statements): void {
            $statements[] = strtok($query, ' ');
        });

        self::assertTrue(Cache::claim(self::KEY, 60));

        self::assertSame(['update'], $statements);
    }

    #[Test]
    public function pruningDeletesWhatExpiredAnHourAgo(): void
    {
        Schema::ensure();
        Cache::put('people:1:t-1', ['members' => ['ada@acme.test']], -3_601);
        Cache::put('people:1:t-2', ['members' => []], -1);
        Cache::put('people:1:t-3', ['members' => []], 60);

        Cache::prune();

        self::assertSame(
            ['people:1:t-2', 'people:1:t-3'],
            Capsule::table(Schema::CACHE)->orderBy('cache_key')->pluck('cache_key')->all(),
        );
    }

    #[Test]
    public function pruningNeverFailsTheCronThatRunsIt(): void
    {
        $this->expectNotToPerformAssertions();
        Capsule::schema()->dropIfExists(Schema::CACHE);

        Cache::prune();
    }

    private function claimsGivenOfThree(): int
    {
        return count(array_filter(
            [1, 2, 3],
            static fn (int $request): bool => Cache::claim(self::KEY, 60),
        ));
    }
}
