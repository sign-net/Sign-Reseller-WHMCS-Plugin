<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Admin;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\ResellerApi\Model\Points;
use SignNet\ResellerApi\Model\PointsBucket;
use SignNet\ResellerApi\Model\PointsPool;
use SignNet\Whmcs\Admin\Dashboard\LapsingCreditView;

final class LapsingCreditViewTest extends TestCase
{
    private const NOW = 1_800_000_000;
    private const DAY = 86_400;

    #[Test]
    public function itListsTheLargestFirstAndCountsTheRest(): void
    {
        $portals = [];
        for ($units = 1; $units <= 22; $units++) {
            $portals[] = self::pool('p' . $units . '.test', $units, self::NOW + self::DAY);
        }
        $html = LapsingCreditView::render(new Points(self::pool('reseller.test', 7, self::NOW), $portals), self::NOW);

        preg_match_all('/<tr><td>([^<]+)<\/td><td>Documents<\/td><td>(\d+)<\/td>/', $html, $rows);
        self::assertSame(['p22.test', 'p21.test', 'p20.test'], array_slice($rows[1], 0, 3));
        self::assertCount(20, $rows[1]);
        self::assertContains('Your own pool', $rows[1]);
        self::assertStringEndsWith('</table><p>and 3 more</p>', $html);
    }

    #[Test]
    public function itLeavesOutWhatLapsesLater(): void
    {
        $points = new Points(self::pool('reseller.test', 7, self::NOW + 8 * self::DAY), []);

        self::assertSame('', LapsingCreditView::render($points, self::NOW));
    }

    private static function pool(string $host, int $units, int $lapsesAt): PointsPool
    {
        $bucket = new PointsBucket(ItemCode::DOCUMENTS, 100, 10, 1_000, [], $units, $units, $lapsesAt * 1_000);

        return new PointsPool('tenant-' . $host, $host, true, [$bucket]);
    }
}
