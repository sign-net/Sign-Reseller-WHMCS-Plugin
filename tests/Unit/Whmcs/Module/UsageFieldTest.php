<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Whmcs\Module\UsageField;
use SignNet\Whmcs\Usage\UsageReading;

final class UsageFieldTest extends TestCase
{
    /** 1 December 2026 and 1 January 2027, 00:00 UTC. */
    private const CYCLE_START = 1_796_083_200_000;
    private const CYCLE_END = 1_798_761_600_000;

    #[Test]
    public function itShowsWhatIsLeftOfEachItem(): void
    {
        $html = UsageField::html(self::reading([
            ItemCode::DOCUMENTS => 100,
            ItemCode::SEATS => 5,
            ItemCode::TEMPLATES => 10,
        ], [
            ItemCode::DOCUMENTS => 97,
            ItemCode::SEATS => 6,
            ItemCode::TEMPLATES => 1,
            ItemCode::NOTARIZATIONS => 3,
        ], [ItemCode::DOCUMENTS => 20]), false);

        self::assertStringContainsString(
            '<tr><td>Documents</td><td>97</td><td>100</td><td>20</td>'
            . '<td>23 <span class="label label-warning">Running low</span></td></tr>',
            $html,
        );
        self::assertStringContainsString(
            '<tr><td>Seats</td><td>6</td><td>5</td><td></td>'
            . '<td><span class="label label-danger">1 past the package</span></td></tr>',
            $html,
        );
        self::assertStringContainsString(
            '<tr><td>Templates</td><td>1</td><td>10</td><td></td><td>9</td></tr>',
            $html,
        );
        self::assertStringContainsString(
            '<tr><td>Notarisations</td><td>3</td><td>0</td><td>0</td><td>From your allowance</td></tr>',
            $html,
        );
    }

    #[Test]
    public function aPortalWithoutAPackageUsesTheResellersAllowance(): void
    {
        $html = UsageField::html(self::reading([], [ItemCode::DOCUMENTS => 4, ItemCode::SEATS => 2]), false);

        self::assertStringContainsString(
            '<tr><td>Documents</td><td>4</td><td>0</td><td>0</td><td>From your allowance</td></tr>'
            . '<tr><td>Seats</td><td>2</td><td>0</td><td></td><td>From your allowance</td></tr>',
            $html,
        );
    }

    #[Test]
    public function itSaysWhenCountingStartedAndWhenItWasRead(): void
    {
        $readAt = time() - 60;

        $html = UsageField::html(self::reading([], [], readAt: $readAt), false);

        self::assertStringContainsString(
            'Documents and notarisations are counted from 2026-12-01 and start again on 2027-01-01; seats and '
            . 'templates are those in use now. Read from Sign.net ' . gmdate('Y-m-d H:i', $readAt) . ' UTC.',
            $html,
        );
        self::assertStringNotContainsString('check that', $html);
    }

    #[Test]
    public function itPointsAtTheCronWhenTheFiguresAreOld(): void
    {
        $html = UsageField::html(self::reading([], [], readAt: time() - 4 * 3_600), false);

        self::assertStringContainsString(
            'It is read about once an hour, so check that WHMCS&#039;s cron is running, and look in the module log.',
            $html,
        );
    }

    #[Test]
    public function itSaysWhenNothingHasBeenReadYet(): void
    {
        self::assertSame(
            'Not read yet. WHMCS\'s cron reads it about once an hour.',
            UsageField::html(null, false),
        );
    }

    /**
     * @param array<string, int> $package
     * @param array<string, int> $used
     * @param array<string, int> $carried
     */
    private static function reading(array $package, array $used, array $carried = [], int $readAt = 0): UsageReading
    {
        return new UsageReading(self::CYCLE_START, self::CYCLE_END, $package, $package, $used, $carried, $readAt);
    }
}
