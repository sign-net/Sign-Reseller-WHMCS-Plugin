<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Usage;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Provisioning\ProductSettings;
use WHMCS\Database\Capsule;

/**
 * When what a service's portal used is read again, or forgotten.
 */
final class PortalUsageTest extends UsageTestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../modules/servers/signnet/signnet.php';
    }

    #[Test]
    public function refreshReadsItAgainAtMostOnceAMinute(): void
    {
        $this->readUse(documents: 90);
        $this->letAnHourPass();
        $this->transport->queueData(R::label());
        $this->queueUse(documents: 95);
        $this->transport->queueData(R::label());

        signnet_refresh($this->params());
        signnet_refresh($this->params());

        self::assertSame(95, self::kept()?->reading->used(ItemCode::DOCUMENTS));
        self::assertSame(0, $this->transport->pendingCount());
    }

    #[Test]
    public function refreshSucceedsWhenOnlyWhatThePortalsUsedCannotBeRead(): void
    {
        $this->queueToken();
        $this->transport->queueData(R::label());
        $this->transport->queueError(403, 'INSUFFICIENT_SCOPE');

        self::assertSame('success', signnet_refresh($this->params()));

        self::assertNull(self::kept());
    }

    #[Test]
    public function unlinkingForgetsIt(): void
    {
        $this->readUse(documents: 130);

        self::assertSame('success', signnet_unlinkPortal($this->params()));

        self::assertNull(self::kept());
    }

    #[Test]
    public function theNextServiceDoesNotPayForWhatADeletedOnesCustomerUsed(): void
    {
        $this->readUse(documents: 90);
        $this->readUse(documents: 130);
        self::assertSame(30, self::extraDocuments());
        Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->delete();
        $this->insertService(202, 'Active', 501);
        $this->transport->queueData(R::labels([R::TENANT_ID => R::HOST]));
        $this->transport->queueData(R::label());

        $linked = signnet_linkPortal($this->params(['serviceid' => 202, 'username' => R::TENANT_ID]));

        self::assertSame('success', $linked);
        self::assertNull(self::kept());
        self::assertSame(202, (new ServiceRepository())->findByTenant(R::TENANT_ID)?->serviceId);
    }

    /**
     * @return iterable<string, array{string, int, int}>
     */
    public static function servicesToLink(): iterable
    {
        yield 'sells what the portal holds' => ['pkg-1', 2, 10];
        yield 'sells another package' => ['pkg-2', 2, 0];
        yield 'sells more of an add-on' => ['pkg-1', 3, 0];
    }

    #[Test]
    #[DataProvider('servicesToLink')]
    public function aLinkedPortalIsCountedOnceItHoldsWhatItsServiceSells(string $package, int $addons, int $extra): void
    {
        $this->queueToken();
        self::assertSame('success', signnet_unlinkPortal($this->params()));
        $this->transport->queueData(R::labels([R::TENANT_ID => R::HOST]));
        $this->transport->queueData(R::label());
        $service = $this->params([
            'username' => R::TENANT_ID,
            'configoption1' => $package,
            'configoption4' => ProductSettings::USAGE_CHARGED,
            'configoptions' => ['addon_SEATS5' => (string) $addons],
        ]);
        self::assertSame('success', signnet_linkPortal($service));

        $this->readUse(documents: 120);
        $this->readUse(documents: 130);

        self::assertSame($extra, self::extraDocuments());
    }
}
