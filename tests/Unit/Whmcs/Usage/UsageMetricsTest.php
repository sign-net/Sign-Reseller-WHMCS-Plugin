<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Usage;

use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Tests\Support\MysqlLocks;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Usage\UsageMetrics;
use WHMCS\Database\Capsule;
use WHMCS\UsageBilling\Contracts\Metrics\MetricInterface;

final class UsageMetricsTest extends UsageTestCase
{
    #[Test]
    public function itListsItsMetricsForAProductWithoutAServer(): void
    {
        $metrics = [];
        foreach ((new UsageMetrics([]))->metrics() as $metric) {
            $metrics[$metric->systemName()] = [
                $metric->displayName(),
                $metric->type(),
                $metric->units()->perUnitName(1),
                $metric->units()->perUnitName(2),
            ];
        }

        self::assertSame([
            'extra_documents' => ['Extra documents', MetricInterface::TYPE_PERIOD_MONTH, 'Document', 'Documents'],
            'extra_notarisations' => [
                'Extra notarisations',
                MetricInterface::TYPE_PERIOD_MONTH,
                'Notarisation',
                'Notarisations',
            ],
            'extra_seats' => ['Extra seats', MetricInterface::TYPE_SNAPSHOT, 'Seat', 'Seats'],
            'extra_templates' => ['Extra templates', MetricInterface::TYPE_SNAPSHOT, 'Template', 'Templates'],
        ], $metrics);
        self::assertSame([], $this->calls());
    }

    #[Test]
    public function itGivesWhmcsWhatEachPortalUsedPastItsPackage(): void
    {
        $this->readUse(documents: 90);
        $this->letAnHourPass();
        $this->queueUse(documents: 104, seats: 6);

        $usage = $this->metrics()->usage();

        self::assertSame([R::TENANT_ID], array_keys($usage));
        self::assertSame(
            ['extra_documents' => 4, 'extra_notarisations' => 0, 'extra_seats' => 1, 'extra_templates' => 0],
            self::values($usage[R::TENANT_ID]),
        );
    }

    #[Test]
    public function whatWhmcsIsToldIsKeptSoThatNextMonthLeavesItOut(): void
    {
        $this->readUse(documents: 90);
        $this->readUse(documents: 104);

        $this->metrics()->usage();

        self::assertSame(0, self::kept()?->toldFor('2000-01')->extra->of(ItemCode::DOCUMENTS));
    }

    #[Test]
    public function whmcsIsToldNothingWhileAnotherProcessHoldsWhatIsKept(): void
    {
        $this->readUse(documents: 90);
        $this->readUse(documents: 104);
        $calls = $this->calls();
        $this->letAnHourPass();
        $locks = new MysqlLocks();
        $locks->areHeldElsewhere = true;

        self::assertSame([], $this->metrics()->usage());
        self::assertSame($calls, $this->calls(), 'The other process is reading Sign.net.');
    }

    #[Test]
    public function itAnswersFromWhatIsKeptWhenSignNetCannotBeRead(): void
    {
        $this->readUse(documents: 90);
        $this->readUse(documents: 104);
        $this->letAnHourPass();
        $this->transport->queueError(400, 'INVALID_QUERY');

        self::assertSame(4, self::values($this->metrics()->usage()[R::TENANT_ID])['extra_documents']);
    }

    #[Test]
    public function itGivesAServerOnlyThePortalsOfItsOwnServices(): void
    {
        $this->readUse(documents: 90);
        Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->update(['server' => $this->serverId + 1]);

        self::assertSame([], $this->metrics()->usage());
    }

    #[Test]
    public function aDeletedPortalStillAnswersForItsServicesLastInvoice(): void
    {
        $this->readUse(documents: 90);
        $this->readUse(documents: 104, seats: 8);
        $this->recordDeletion();
        self::assertSame(
            ['extra_documents' => 4, 'extra_notarisations' => 0, 'extra_seats' => 3, 'extra_templates' => 0],
            self::values($this->metrics()->tenantUsage(R::TENANT_ID)),
        );

        Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->update(['domainstatus' => 'Terminated']);

        self::assertSame([], $this->metrics()->usage());
    }

    #[Test]
    public function nobodyHasASeatOnADeletedPortalWhoseServiceWhmcsStillBills(): void
    {
        $this->readUse(documents: 90);
        $this->readUse(documents: 104, seats: 8);
        $this->recordDeletion();

        self::assertSame(
            ['extra_documents' => 4, 'extra_notarisations' => 0, 'extra_seats' => 0, 'extra_templates' => 0],
            self::values($this->metrics()->usage()[R::TENANT_ID]),
        );
        self::assertSame(0, self::values($this->metrics()->tenantUsage(R::TENANT_ID))['extra_seats']);
    }

    #[Test]
    public function nobodyHasASeatOnAPortalSignNetNoLongerLists(): void
    {
        $this->readUse(documents: 90);
        $this->readUse(documents: 104, seats: 8);
        $this->letAnHourPass();
        $this->transport->queueData(['privateLabels' => [], 'total' => 0] + R::utilisation([], []));
        $this->transport->queueData(['byPrivateLabel' => []] + R::quota());

        self::assertSame(
            ['extra_documents' => 4, 'extra_notarisations' => 0, 'extra_seats' => 0, 'extra_templates' => 0],
            self::values($this->metrics()->tenantUsage(R::TENANT_ID)),
        );
        self::assertSame(0, $this->transport->pendingCount(), 'Sign.net was not read.');
    }

    #[Test]
    public function aServiceWithoutAPortalHasNoUsage(): void
    {
        $this->readUse(documents: 90);

        self::assertSame(
            [null, null, null, null],
            array_values(self::values($this->metrics()->tenantUsage(''))),
        );
    }

    #[Test]
    public function aFailureOfThePluginNeverReachesWhmcs(): void
    {
        Capsule::schema()->drop('tblhosting');

        self::assertSame([], $this->metrics()->usage());
        self::assertStringStartsWith(
            'Sign.net: usage could not be given to WHMCS: ',
            WhmcsFake::activityMessages()[0],
        );
    }

    private function recordDeletion(): void
    {
        $links = new ServiceRepository();
        $link = $links->find(self::SERVICE_ID);
        self::assertNotNull($link);
        self::assertTrue($links->saveDeletion($link));
    }

    private function metrics(): UsageMetrics
    {
        return new UsageMetrics(['serverid' => $this->serverId]);
    }

    /**
     * @param array<MetricInterface> $metrics
     *
     * @return array<string, float|int|null>
     */
    private static function values(array $metrics): array
    {
        $values = [];
        foreach ($metrics as $metric) {
            $values[$metric->systemName()] = $metric->usage()?->value();
        }

        return $values;
    }
}
