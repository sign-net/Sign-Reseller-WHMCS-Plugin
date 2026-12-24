<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Unit\Whmcs\Usage\UsageTestCase;
use SignNet\Whmcs\Admin\Dashboard\UpsellList;
use SignNet\Whmcs\Admin\Dashboard\UpsellView;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Usage\ExtraCharges;
use SignNet\Whmcs\Usage\PortalUse;
use SignNet\Whmcs\Usage\UsageReading;
use SignNet\Whmcs\Usage\UsageRepository;
use WHMCS\Database\Capsule;

final class UpsellListTest extends UsageTestCase
{
    /**
     * @param array<string, int> $used
     */
    #[Test]
    #[DataProvider('usesOfAPackage')]
    public function itSaysWhatIsLeftOfWhatRunsLow(array $used, string ...$details): void
    {
        $this->keep($used);

        $items = (new UpsellList())->build();

        if ($details === []) {
            self::assertSame([], $items);

            return;
        }
        self::assertCount(1, $items);
        self::assertSame($details, $items[0]->details);
        self::assertSame(R::HOST, $items[0]->hostname);
        self::assertSame('clientsservices.php?userid=7&id=101', $items[0]->serviceUrl());
    }

    /**
     * @return iterable<string, list<mixed>> What a portal used of 100 documents, 5 seats and 10 templates.
     */
    public static function usesOfAPackage(): iterable
    {
        yield 'plenty left' => [[ItemCode::DOCUMENTS => 79, ItemCode::SEATS => 4, ItemCode::NOTARIZATIONS => 9]];
        yield 'few documents left' => [[ItemCode::DOCUMENTS => 88], 'Documents: 12 left of 100'];
        yield 'every seat taken, and too many documents' => [
            [ItemCode::DOCUMENTS => 104, ItemCode::SEATS => 5],
            'Documents: 4 past the 100 it can use',
            'Seats: all 5 in use',
        ];
    }

    #[Test]
    public function itLeavesOutPortalsNobodyUses(): void
    {
        $this->keep([ItemCode::DOCUMENTS => 100]);
        Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->update(['domainstatus' => 'Suspended']);
        self::assertSame([], (new UpsellList())->build());

        foreach (['Active', 'Completed'] as $status) {
            Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->update(['domainstatus' => $status]);
            self::assertCount(1, (new UpsellList())->build(), $status);
        }

        $links = new ServiceRepository();
        $link = $links->find(self::SERVICE_ID);
        self::assertNotNull($link);
        $links->save($link->with(['state' => ServiceLink::STATE_TERMINATED]));
        self::assertSame([], (new UpsellList())->build());
    }

    #[Test]
    public function itLeavesOutThePortalOfADeletedServiceWhoseIdANewerOneHas(): void
    {
        $this->keep([ItemCode::DOCUMENTS => 100]);
        Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->update(['orderid' => 600, 'userid' => 8]);

        self::assertSame([], (new UpsellList())->build());
    }

    #[Test]
    public function thePanelLinksEachPortalToItsService(): void
    {
        $this->keep([ItemCode::DOCUMENTS => 88]);

        $html = UpsellView::render((new UpsellList())->build(), 0);

        self::assertStringContainsString('Offer their customers a bigger package or an add-on.', $html);
        self::assertStringContainsString(
            '<a href="clientsservices.php?userid=7&amp;id=101">#101</a></td><td>' . R::HOST . '</td>'
            . '<td><strong>Running low</strong><ul><li>Documents: 12 left of 100</li></ul></td>',
            $html,
        );
        self::assertStringNotContainsString('Not read', $html);
    }

    #[Test]
    public function thePanelCountsThePortalsTheCronHasNotReadLately(): void
    {
        self::assertSame(0, (new UpsellList())->notRead(), 'Made a moment ago.');
        Capsule::table(Schema::SERVICES)->update(['updated_at' => time() - 3 * 3_600 - 60]);
        self::assertSame(1, (new UpsellList())->notRead(), 'Never read.');

        $this->keep([ItemCode::DOCUMENTS => 88], time() - 3 * 3_600 - 60);
        $list = new UpsellList();
        self::assertSame(1, $list->notRead());
        self::assertStringContainsString(
            'Not read in the last 3 hours: 1 of your portals. While you have a Sign.net plan, WHMCS&#039;s cron reads '
                . 'them about once an hour, so check that it is running, and look in the module log.',
            UpsellView::render([], $list->notRead()),
        );
        self::assertStringNotContainsString('No portal is running low', UpsellView::render([], $list->notRead()));

        $this->keep([ItemCode::DOCUMENTS => 88]);
        self::assertSame(0, (new UpsellList())->notRead());
    }

    /**
     * @param array<string, int> $used
     */
    private function keep(array $used, ?int $readAt = null): void
    {
        $package = [ItemCode::DOCUMENTS => 100, ItemCode::SEATS => 5, ItemCode::TEMPLATES => 10];
        (new UsageRepository())->save(new PortalUse(
            R::TENANT_ID,
            new UsageReading(1_000, 2_000, $package, $package, $used, [], $readAt ?? time()),
            new ExtraCharges(),
        ));
    }
}
