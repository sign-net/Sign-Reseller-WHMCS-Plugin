<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Provisioning;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\ResellerApi\Model\Quota;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\Provisioning\Allowance;
use SignNet\Whmcs\Provisioning\PlanException;

final class AllowanceTest extends TestCase
{
    #[Test]
    public function aNewPortalTakesWhatItIsToHold(): void
    {
        $allowance = new Allowance(Quota::fromArray(R::quota(['seats' => 24, 'documents' => 500])));

        self::assertSame(
            'seats: 25 needed, 24 left (1 over)',
            Allowance::describe($allowance->shortfalls(['seats' => 25, 'documents' => 500])),
        );
    }

    #[Test]
    public function anItemThePlanHasNoneOfIsShortOfAllThatIsWanted(): void
    {
        $listed = new Allowance(Quota::fromArray(R::quota(['seats' => 20, 'templates' => 0])));
        $missing = new Allowance(Quota::fromArray(R::quota(['seats' => 20])));

        foreach ([$listed, $missing] as $allowance) {
            self::assertSame(
                'templates: 1 needed, 0 left (1 over)',
                Allowance::describe($allowance->shortfalls(['seats' => 20, 'templates' => 1])),
            );
        }
    }

    #[Test]
    #[DataProvider('plansWithoutASeatLeft')]
    public function aNewPortalTakesASeatForItsOwnerWhateverItsPackageGives(
        int $includedQty,
        ?int $overageBundleSize,
        string $tenantId,
        string $expected,
    ): void {
        $quota = R::quota(['documents' => 10, 'seats' => 0]);
        $seats = ['includedQty' => $includedQty, 'overageBundleSize' => $overageBundleSize];
        $quota['items'][1] = $seats + $quota['items'][1];
        $allowance = new Allowance(Quota::fromArray($quota), $tenantId);

        self::assertSame($expected, Allowance::describe($allowance->shortfalls(['documents' => 10])));
    }

    /**
     * @return iterable<string, array{int, int|null, string, string}>
     */
    public static function plansWithoutASeatLeft(): iterable
    {
        yield 'every seat it includes is taken' => [20, 0, '', 'seats: 1 needed, 0 left (1 over, not billed)'];
        yield 'it includes none and bills them' => [
            0,
            5,
            '',
            'seats: 1 needed, 0 left (1 over, billed in bundles of 5)',
        ];
        yield 'it does not count seats' => [0, 0, '', ''];
        yield 'an older Sign.net API does not say' => [0, null, '', ''];
        yield 'the portal exists, and its owner has a seat' => [20, 5, R::TENANT_ID, ''];
    }

    /**
     * An allowance of 1000 documents. The portal holds 100, or what is said, and used some of them.
     *
     * @return iterable<string, array{0: int, 1: int, 2: int, 3: int, 4: string, 5?: int}>
     */
    public static function changes(): iterable
    {
        yield 'as many as it holds fit a full allowance' => [0, 0, 0, 100, ''];
        yield 'and so they do whatever it used of them' => [0, 0, 60, 100, ''];
        yield 'fewer than it holds fit' => [0, 0, 60, 50, ''];
        yield 'one more than it holds does not fit' => [0, 0, 60, 101, 'documents: 101 needed, 100 left (1 over)'];
        yield 'what is left adds to what it holds' => [50, 0, 60, 150, ''];
        yield 'and no more than that' => [50, 0, 60, 151, 'documents: 151 needed, 150 left (1 over)'];
        yield 'fewer fit even while the reseller is past the allowance' => [0, 40, 0, 99, ''];
        yield 'as many fit then too' => [0, 40, 0, 100, ''];
        yield 'more do not, and the overrun counts' => [0, 40, 0, 101, 'documents: 101 needed, 60 left (41 over)'];
        yield 'a portal past its package takes nothing more until the new one covers its use' => [0, 0, 120, 120, ''];
        yield 'and then takes what goes past its use' => [0, 0, 120, 121, 'documents: 121 needed, 120 left (1 over)'];
        yield 'a portal with no package has only its use' => [0, 0, 1, 2, 'documents: 2 needed, 1 left (1 over)', 0];
        yield 'which its package covers' => [9, 0, 1, 10, '', 0];
        yield 'far past the allowance nothing is left' => [0, 500, 0, 101, 'documents: 101 needed, 0 left (101 over)'];
    }

    #[Test]
    #[DataProvider('changes')]
    public function aChangeTakesOnlyWhatGoesPastWhatThePortalHoldsAndUsed(
        int $remaining,
        int $overAllocatedBy,
        int $used,
        int $wanted,
        string $expected,
        int $held = 100,
    ): void {
        $allowance = new Allowance(
            self::quota($remaining, $overAllocatedBy, $used),
            R::TENANT_ID,
            ['documents' => $held],
        );

        self::assertSame(
            $expected,
            Allowance::describe($allowance->shortfalls(['documents' => $wanted], ['documents' => $held])),
        );
    }

    #[Test]
    public function halfwayThroughASwapThePortalMayHaveAsMuchAsItBeganWith(): void
    {
        // The reseller is 40 past the allowance once the portal's 100 are given up.
        $allowance = new Allowance(self::quota(0, 40, 0), R::TENANT_ID, []);

        self::assertSame([], $allowance->shortfalls(['documents' => 100], ['documents' => 100]));
        self::assertSame(
            'documents: 101 needed, 0 left (101 over)',
            Allowance::describe($allowance->shortfalls(['documents' => 101], ['documents' => 100])),
        );
    }

    #[Test]
    public function aResellerOnNoPlanIsToldSo(): void
    {
        $this->expectException(PlanException::class);
        $this->expectExceptionMessage('Sign.net has not put your reseller account on a plan yet');

        new Allowance(Quota::fromArray(ApiFixtures::quotaWithoutPlan()));
    }

    private static function quota(int $remaining, int $overAllocatedBy, int $used): Quota
    {
        $quota = R::quota(['documents' => $remaining], ['documents' => $used]);
        $quota['items'][0]['overAllocatedBy'] = $overAllocatedBy;

        return Quota::fromArray($quota);
    }
}
