<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Whmcs\Module\ClientUsage;
use SignNet\Whmcs\Usage\UsageReading;

final class ClientUsageTest extends TestCase
{
    protected function setUp(): void
    {
        WhmcsFake::reset();
    }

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
                [
                    'item' => 'Documents',
                    'used' => 97,
                    'covered' => 120,
                    'carried' => 20,
                    'text' => 'Documents: 97 of 120 used (20 of the 120 carried over)',
                    'past' => '',
                    'isRunningLow' => true,
                ],
                [
                    'item' => 'Seats',
                    'used' => 6,
                    'covered' => 5,
                    'carried' => 0,
                    'text' => 'Seats: 6 of 5 used',
                    'past' => '1 over',
                    'isRunningLow' => true,
                ],
                [
                    'item' => 'Notarisations',
                    'used' => 3,
                    'covered' => 0,
                    'carried' => 0,
                    'text' => 'Notarisations: 3 used; your package includes none',
                    'past' => '',
                    'isRunningLow' => false,
                ],
            ],
            'isRunningLow' => true,
            'hasCarried' => true,
            'counted' => 'Documents and notarisations are counted from 01/12/2026 and start again on 01/01/2027.',
        ], $variables);
    }

    #[Test]
    public function aPlanThatNeverRenewsHasNoDayToStartAgain(): void
    {
        $variables = ClientUsage::variables(new UsageReading(1_796_083_200_000, null, [], [], [], [], 0));

        self::assertSame([], $variables['items']);
        self::assertFalse($variables['isRunningLow']);
        self::assertFalse($variables['hasCarried']);
        self::assertSame('Documents and notarisations are counted from 01/12/2026.', $variables['counted']);
    }
}
