<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Usage;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Whmcs\Usage\UsageReading;

final class UsageReadingTest extends TestCase
{
    #[Test]
    public function aCycleCoversTheMostDocumentsThePackageGaveInIt(): void
    {
        $reading = self::reading(
            allocated: [ItemCode::DOCUMENTS => 50, ItemCode::SEATS => 5],
            allocatedInCycle: [ItemCode::DOCUMENTS => 200, ItemCode::SEATS => 20],
            used: [ItemCode::DOCUMENTS => 210, ItemCode::SEATS => 8],
        );

        self::assertSame(200, $reading->covered(ItemCode::DOCUMENTS));
        self::assertSame(10, $reading->pastPackage(ItemCode::DOCUMENTS));
        self::assertSame(5, $reading->covered(ItemCode::SEATS), 'Seats are held, so a smaller package counts at once.');
        self::assertSame(3, $reading->pastPackage(ItemCode::SEATS));
    }

    #[Test]
    public function whatWasCarriedOverIsUsedBeforeAnythingIsExtra(): void
    {
        $reading = self::reading(
            allocated: [ItemCode::DOCUMENTS => 100],
            allocatedInCycle: [ItemCode::DOCUMENTS => 100],
            used: [ItemCode::DOCUMENTS => 115, ItemCode::NOTARIZATIONS => 4],
            carried: [ItemCode::DOCUMENTS => 20],
        );

        self::assertSame(120, $reading->covered(ItemCode::DOCUMENTS));
        self::assertSame(0, $reading->pastPackage(ItemCode::DOCUMENTS));
        self::assertSame(4, $reading->pastPackage(ItemCode::NOTARIZATIONS), 'The package gives none.');
    }

    #[Test]
    public function itRunsLowWithAFifthLeftOrNoSeatFree(): void
    {
        $package = [ItemCode::DOCUMENTS => 90, ItemCode::SEATS => 5];
        $reading = static fn (int $documents, int $seats): UsageReading => self::reading(
            allocated: $package,
            allocatedInCycle: $package,
            used: [ItemCode::DOCUMENTS => $documents, ItemCode::SEATS => $seats, ItemCode::NOTARIZATIONS => 9],
            carried: [ItemCode::DOCUMENTS => 10],
        );

        self::assertFalse($reading(79, 4)->isRunningLow(ItemCode::DOCUMENTS));
        self::assertFalse($reading(79, 4)->isRunningLow(ItemCode::SEATS));
        self::assertTrue($reading(80, 5)->isRunningLow(ItemCode::DOCUMENTS));
        self::assertTrue($reading(80, 5)->isRunningLow(ItemCode::SEATS));
        self::assertSame(20, $reading(80, 5)->left(ItemCode::DOCUMENTS));
        self::assertTrue($reading(130, 9)->isRunningLow(ItemCode::DOCUMENTS));
        self::assertSame(0, $reading(130, 9)->left(ItemCode::DOCUMENTS));
        self::assertFalse($reading(80, 5)->isRunningLow(ItemCode::NOTARIZATIONS), 'The package gives none.');
    }

    #[Test]
    public function theOnlySeatOfAPackageIsNotRunningLowOnceItsOwnerHasIt(): void
    {
        $reading = static fn (int $seats): UsageReading => self::reading(
            allocated: [ItemCode::SEATS => 1],
            used: [ItemCode::SEATS => $seats],
        );

        self::assertFalse($reading(1)->isRunningLow(ItemCode::SEATS));
        self::assertTrue($reading(2)->isRunningLow(ItemCode::SEATS));
    }

    #[Test]
    public function aPortalGivenNothingHoldsNoPackage(): void
    {
        self::assertFalse(self::reading(allocated: [ItemCode::DOCUMENTS => 0, ItemCode::SEATS => 0])->hasPackage());
        self::assertTrue(self::reading(allocated: [ItemCode::DOCUMENTS => 0, ItemCode::SEATS => 1])->hasPackage());
    }

    #[Test]
    public function itSurvivesBeingStored(): void
    {
        $reading = self::reading(
            allocated: [ItemCode::DOCUMENTS => 50],
            allocatedInCycle: [ItemCode::DOCUMENTS => 200],
            used: [ItemCode::DOCUMENTS => 210],
            carried: [ItemCode::DOCUMENTS => 3],
        );
        $stored = json_decode((string) json_encode($reading->toArray()), true);

        self::assertIsArray($stored);
        self::assertEquals($reading, UsageReading::fromArray($stored));
    }

    #[Test]
    public function itRefusesWhatIsNotAReading(): void
    {
        $this->expectException(\UnexpectedValueException::class);

        UsageReading::fromArray(['used' => []]);
    }

    /**
     * @param array<string, int> $allocated
     * @param array<string, int> $allocatedInCycle
     * @param array<string, int> $used
     * @param array<string, int> $carried
     */
    private static function reading(
        array $allocated = [],
        array $allocatedInCycle = [],
        array $used = [],
        array $carried = [],
    ): UsageReading {
        return new UsageReading(1_000, 2_000, $allocated, $allocatedInCycle, $used, $carried, 1_700_000_000);
    }
}
