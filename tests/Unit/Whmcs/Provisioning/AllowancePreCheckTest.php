<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Provisioning;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\ResellerApi\Model\Addon;
use SignNet\ResellerApi\Model\Package;
use SignNet\ResellerApi\Model\Quota;
use SignNet\ResellerApi\Model\Warning;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\Provisioning\AllowancePreCheck;
use SignNet\Whmcs\Provisioning\PlanException;

final class AllowancePreCheckTest extends TestCase
{
    #[Test]
    public function anOrderTakesThePackageAndEveryUnitOfEachAddon(): void
    {
        $quota = Quota::fromArray(R::quota(['seats' => 24, 'documents' => 500]));

        $shortfalls = AllowancePreCheck::orderShortfalls(
            $quota,
            self::package(['seats' => 10, 'documents' => 500]),
            [self::addon(['seats' => 5], 3)],
        );

        self::assertSame(['seats: 25 needed, 24 left (1 over)'], self::described($shortfalls));
    }

    #[Test]
    public function anItemThePlanDoesNotListIsNotChecked(): void
    {
        $quota = Quota::fromArray(R::quota(['seats' => 20, 'documents' => 100]));
        $package = self::package(['seats' => 20, 'documents' => 150, 'templates' => 1]);

        self::assertSame(
            ['documents: 150 needed, 100 left (50 over)'],
            self::described(AllowancePreCheck::orderShortfalls($quota, $package, [])),
            'Sign.net asks for no confirmation about templates either.',
        );
        self::assertSame(
            ['documents: 150 needed, 100 left (50 over)'],
            self::described(AllowancePreCheck::swapShortfalls($quota, [], [], $package, [])),
        );
    }

    /**
     * An allowance of 1000 documents, of which the portal holds 100 and used some.
     *
     * @return iterable<string, array{int, int, int, int, list<string>}>
     */
    public static function swaps(): iterable
    {
        yield 'what the portal holds makes room for as much' => [0, 0, 0, 100, []];
        yield 'one more than it holds does not fit a full allowance' => [
            0, 0, 0, 101, ['documents: 101 needed, 100 left (1 over)'],
        ];
        yield 'what it used counts until the new package covers it' => [
            0, 0, 30, 100, ['documents: 100 needed, 70 left (30 over)'],
        ];
        yield 'what is left adds to what it holds' => [50, 0, 0, 150, []];
        yield 'an allowance gone past is made good first' => [
            0, 40, 0, 100, ['documents: 100 needed, 60 left (40 over)'],
        ];
        yield 'a portal past its own package gives nothing back' => [
            0, 0, 120, 1, ['documents: 1 needed, 0 left (1 over)'],
        ];
    }

    /**
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('swaps')]
    public function aSwapIsCheckedOnceThePortalGivesUpWhatItHolds(
        int $remaining,
        int $overAllocatedBy,
        int $used,
        int $wanted,
        array $expected,
    ): void {
        $shortfalls = AllowancePreCheck::swapShortfalls(
            self::documentsQuota($remaining, $overAllocatedBy),
            ['documents' => 100],
            ['documents' => $used],
            self::package(['documents' => $wanted]),
            [],
        );

        self::assertSame($expected, self::described($shortfalls));
    }

    #[Test]
    public function anAddonOfASwapIsCheckedAgainstWhatTheNewPackageLeaves(): void
    {
        $shortfalls = AllowancePreCheck::swapShortfalls(
            self::documentsQuota(20, 0),
            ['documents' => 100],
            ['documents' => 30],
            self::package(['documents' => 60]),
            [self::addon(['documents' => 25], 2), self::addon(['documents' => 25], 1)],
        );

        self::assertSame(
            ['documents: 25 needed, 10 left (15 over)'],
            self::described($shortfalls),
            'The package takes 60 of 120 and the first add-on 50, so 10 are left for the second.',
        );
    }

    #[Test]
    public function aResellerOnNoPlanIsToldSo(): void
    {
        $this->expectException(PlanException::class);
        $this->expectExceptionMessage('Sign.net has not put your reseller account on a plan yet');

        AllowancePreCheck::requirePlan(Quota::fromArray(ApiFixtures::quotaWithoutPlan()));
    }

    /**
     * @param array<string, int> $items
     */
    private static function package(array $items): Package
    {
        return Package::fromArray(R::package('pkg-1', $items));
    }

    /**
     * @param array<string, int> $grants
     *
     * @return array{Addon, int}
     */
    private static function addon(array $grants, int $quantity): array
    {
        return [Addon::fromArray(R::addon('add-1', 'MORE', $grants)), $quantity];
    }

    private static function documentsQuota(int $remaining, int $overAllocatedBy): Quota
    {
        $quota = R::quota(['documents' => $remaining]);
        $quota['items'][0]['overAllocatedBy'] = $overAllocatedBy;

        return Quota::fromArray($quota);
    }

    /**
     * @param list<Warning> $shortfalls
     *
     * @return list<string>
     */
    private static function described(array $shortfalls): array
    {
        return array_map(AllowancePreCheck::describe(...), $shortfalls);
    }
}
