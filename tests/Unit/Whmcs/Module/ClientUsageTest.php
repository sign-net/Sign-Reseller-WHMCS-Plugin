<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Whmcs\Module\ClientUsage;
use SignNet\Whmcs\Usage\UsageReading;

final class ClientUsageTest extends TestCase
{
    #[Test]
    public function itListsWhatTheCustomerHasOrUsed(): void
    {
        $package = [ItemCode::DOCUMENTS => 100, ItemCode::SEATS => 5];
        $variables = ClientUsage::variables(new UsageReading(
            1_796_083_200_000,
            1_798_761_600_000,
            $package,
            $package,
            [ItemCode::DOCUMENTS => 97, ItemCode::SEATS => 6, ItemCode::NOTARIZATIONS => 3],
            [ItemCode::DOCUMENTS => 20],
            0,
        ));

        self::assertSame([
            'items' => [
                self::item('Documents', used: 97, covered: 120, carried: 20, isRunningLow: true),
                self::item('Seats', used: 6, covered: 5, past: 1, isRunningLow: true),
                self::item('Notarisations', used: 3, covered: 0),
            ],
            'isRunningLow' => true,
            'hasCarried' => true,
            'countedFrom' => '1 December 2026',
            'startsAgain' => '1 January 2027',
        ], $variables);
    }

    #[Test]
    public function aPlanThatNeverRenewsHasNoDayToStartAgain(): void
    {
        $variables = ClientUsage::variables(new UsageReading(1_796_083_200_000, null, [], [], [], [], 0));

        self::assertSame([], $variables['items']);
        self::assertFalse($variables['isRunningLow']);
        self::assertFalse($variables['hasCarried']);
        self::assertNull($variables['startsAgain']);
    }

    /**
     * @return array<string, mixed>
     */
    private static function item(
        string $item,
        int $used,
        int $covered,
        int $carried = 0,
        int $past = 0,
        bool $isRunningLow = false,
    ): array {
        return compact('item', 'used', 'covered', 'carried', 'past', 'isRunningLow');
    }
}
