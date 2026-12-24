<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Usage;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Whmcs\Usage\ExtraCharges;
use SignNet\Whmcs\Usage\UsageReading;

/**
 * A portal whose package gives 100 documents, 2 seats and 5 templates, read again and again, and WHMCS told now and
 * then what to charge.
 */
final class ExtraChargesTest extends TestCase
{
    private const FIRST_CYCLE = 1_000;
    private const SECOND_CYCLE = 2_000;

    private ExtraCharges $extra;

    protected function setUp(): void
    {
        parent::setUp();
        $this->extra = new ExtraCharges();
    }

    #[Test]
    public function itChargesWhatGoesPastThePackage(): void
    {
        $this->read(documents: 0);
        $this->read(documents: 100);
        self::assertSame(0, $this->told('2026-01'));

        $this->read(documents: 103);

        self::assertSame(3, $this->told('2026-01'));
    }

    #[Test]
    public function itNeverChargesForWhatWasUsedBeforeItStartedCounting(): void
    {
        $this->read(documents: 140);
        self::assertSame(0, $this->told('2026-01'));

        $this->read(documents: 142);

        self::assertSame(2, $this->told('2026-01'));
    }

    #[Test]
    public function itTellsAMonthOnlyWhatEarlierMonthsOfTheSameCycleWereNotTold(): void
    {
        $this->read(documents: 0);
        $this->read(documents: 110);
        self::assertSame(10, $this->told('2026-01'));

        self::assertSame(0, $this->told('2026-02'));
        $this->read(documents: 115);
        self::assertSame(5, $this->told('2026-02'));
        self::assertSame(5, $this->told('2026-02'), 'Asking again changes nothing.');
    }

    #[Test]
    public function itGivesTheNextMonthWhatWasUsedAfterWhmcsLastAsked(): void
    {
        $this->read(documents: 0);
        $this->read(documents: 110);
        self::assertSame(10, $this->told('2026-01'));
        $this->read(documents: 112);

        self::assertSame(2, $this->told('2026-02'));
    }

    #[Test]
    public function itAddsUpTheCyclesThatEndInAMonth(): void
    {
        $this->read(documents: 0);
        $this->read(documents: 110);
        self::assertSame(10, $this->told('2026-01'));
        $this->read(documents: 114);

        $this->read(documents: 1, cycle: self::SECOND_CYCLE);
        self::assertSame(14, $this->told('2026-01'));

        $this->read(documents: 107, cycle: self::SECOND_CYCLE);
        self::assertSame(21, $this->told('2026-01'));
        self::assertSame(0, $this->told('2026-02'));
        $this->read(documents: 108, cycle: self::SECOND_CYCLE);
        self::assertSame(1, $this->told('2026-02'));
    }

    #[Test]
    public function itGivesTheNextMonthTheEndOfACycleThatEndedWithTheMonth(): void
    {
        $this->read(documents: 0);
        $this->read(documents: 110);
        self::assertSame(10, $this->told('2026-01'));
        $this->read(documents: 113);

        $this->read(documents: 0, cycle: self::SECOND_CYCLE);

        self::assertSame(3, $this->told('2026-02'));
    }

    #[Test]
    public function aBiggerPackageTakesBackWhatThisMonthWasTold(): void
    {
        $this->read(documents: 0);
        $this->read(documents: 110);
        self::assertSame(10, $this->told('2026-01'));

        $this->read(documents: 111, included: 200);

        self::assertSame(0, $this->told('2026-01'));
    }

    #[Test]
    public function aBiggerPackageNeverMakesACycleChargeTheSameAmountTwice(): void
    {
        $this->read(documents: 0);
        $this->read(documents: 110);
        self::assertSame(10, $this->told('2026-01'));
        self::assertSame(0, $this->told('2026-02'));

        $this->read(documents: 208, included: 200);
        self::assertSame(0, $this->told('2026-02'), 'January was charged 10 past the old package.');

        $this->read(documents: 213, included: 200);
        self::assertSame(3, $this->told('2026-02'));
        $this->read(documents: 204, included: 200, cycle: self::SECOND_CYCLE);
        self::assertSame(7, $this->told('2026-02'), 'A new cycle owes nothing to the one before.');
    }

    #[Test]
    public function aBiggerPackageCoversWhatWasUsedBeforeCountingStartedToo(): void
    {
        $this->read(documents: 140);
        $this->read(documents: 150, included: 200);

        $this->read(documents: 230, included: 200);

        self::assertSame(30, $this->told('2026-01'));
    }

    #[Test]
    public function aNewPackageNeverMakesExtraOfWhatWasCoveredWhenItWasUsed(): void
    {
        $this->read(documents: 0, carried: 60);
        $this->read(documents: 155, carried: 60);

        $this->read(documents: 155, included: 150);
        self::assertSame(0, $this->told('2026-01'), 'Sign.net ends what was carried over with the old package.');

        $this->read(documents: 158, included: 150);
        self::assertSame(3, $this->told('2026-01'));
    }

    #[Test]
    public function whatAMonthWasToldTooMuchComesOffTheNextCycle(): void
    {
        $this->read(documents: 0);
        $this->read(documents: 102);
        self::assertSame(2, $this->told('2026-01'));

        $this->read(documents: 105, carried: 6);
        self::assertSame(0, $this->told('2026-02'), 'Sign.net has closed the cycle before, which left 6.');

        $this->read(documents: 103, cycle: self::SECOND_CYCLE);
        self::assertSame(1, $this->told('2026-02'));
    }

    #[Test]
    public function nothingIsExtraWhileThePortalDoesNotHoldWhatWasOrdered(): void
    {
        $this->read(documents: 0);
        $this->read(documents: 110, seats: 4);
        self::assertSame(10, $this->told('2026-01'));

        $this->read(documents: 150, seats: 4, holdsItsOrder: false);
        self::assertSame(0, $this->told('2026-01'));
        self::assertSame(0, $this->extra->of(ItemCode::SEATS));

        $this->read(documents: 151, seats: 4);
        self::assertSame(51, $this->told('2026-01'), 'The upgrade was called off, so the old package counts again.');
        self::assertSame(2, $this->extra->of(ItemCode::SEATS));
    }

    #[Test]
    public function whatWasCoveredWhileAnOrderWaitedIsNeverExtraLater(): void
    {
        $this->read(documents: 0, carried: 60);
        $this->read(documents: 155, carried: 60, holdsItsOrder: false);

        $this->read(documents: 155, included: 150);
        self::assertSame(0, $this->told('2026-01'), 'The approved package ends what was carried over.');

        $this->read(documents: 157, included: 150);
        self::assertSame(2, $this->told('2026-01'));
    }

    #[Test]
    public function whatAnEndedMonthWasToldStandsWhenTheCycleEndsWhileAnOrderWaits(): void
    {
        $this->read(documents: 0);
        $this->read(documents: 110);
        self::assertSame(10, $this->told('2026-01'));
        self::assertSame(0, $this->told('2026-02'));

        $this->read(documents: 112, holdsItsOrder: false);
        $this->read(documents: 0, cycle: self::SECOND_CYCLE, holdsItsOrder: false);
        self::assertSame(0, $this->told('2026-02'));

        $this->read(documents: 212, included: 200, cycle: self::SECOND_CYCLE);
        self::assertSame(12, $this->told('2026-02'), 'January was rightly told 10.');
    }

    #[Test]
    public function countingWaitsForAPortalThatHoldsWhatWasOrdered(): void
    {
        $this->read(documents: 130, holdsItsOrder: false);
        $this->read(documents: 135);
        self::assertSame(0, $this->told('2026-01'));

        $this->read(documents: 136);

        self::assertSame(1, $this->told('2026-01'));
    }

    #[Test]
    public function seatsAndTemplatesAreChargedAsTheyStand(): void
    {
        $this->read(documents: 0, seats: 5, templates: 4);
        self::assertSame(0, $this->told('2026-01'));
        self::assertSame(3, $this->extra->of(ItemCode::SEATS));
        self::assertSame(0, $this->extra->of(ItemCode::TEMPLATES));

        self::assertSame(0, $this->told('2026-02'));
        self::assertSame(3, $this->extra->of(ItemCode::SEATS), 'They are still held in the next month.');

        $this->read(documents: 0, seats: 1, templates: 7);
        self::assertSame(0, $this->extra->of(ItemCode::SEATS));
        self::assertSame(2, $this->extra->of(ItemCode::TEMPLATES));
    }

    private function read(
        int $documents,
        int $seats = 1,
        int $templates = 0,
        int $included = 100,
        int $cycle = self::FIRST_CYCLE,
        bool $holdsItsOrder = true,
        int $carried = 0,
    ): void {
        $allocated = [ItemCode::DOCUMENTS => $included, ItemCode::SEATS => 2, ItemCode::TEMPLATES => 5];
        $this->extra = self::storedAndRead($this->extra->after(new UsageReading(
            $cycle,
            null,
            $allocated,
            $allocated,
            [ItemCode::DOCUMENTS => $documents, ItemCode::SEATS => $seats, ItemCode::TEMPLATES => $templates],
            [ItemCode::DOCUMENTS => $carried],
            0,
        ), $holdsItsOrder));
    }

    /**
     * How many documents WHMCS is told to charge for $month.
     */
    private function told(string $month): int
    {
        $this->extra = self::storedAndRead($this->extra->toldFor($month));

        return $this->extra->of(ItemCode::DOCUMENTS);
    }

    private static function storedAndRead(ExtraCharges $extra): ExtraCharges
    {
        $stored = json_decode((string) json_encode($extra->toArray()), true);
        self::assertIsArray($stored);
        $read = ExtraCharges::fromArray($stored);
        self::assertEquals($extra, $read);

        return $read;
    }
}
