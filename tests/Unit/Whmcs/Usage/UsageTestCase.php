<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Usage;

use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Whmcs\Db\Cache;
use SignNet\Whmcs\Provisioning\ProductSettings;
use SignNet\Whmcs\Usage\PortalUse;
use SignNet\Whmcs\Usage\UsageReader;
use SignNet\Whmcs\Usage\UsageRepository;
use WHMCS\Database\Capsule;

/**
 * Service 101 with the portal SignNetResponses describes, whose package gives 100 documents and 5 seats.
 */
abstract class UsageTestCase extends ModuleTestCase
{
    private const PRODUCT_ID = 3;

    protected function setUp(): void
    {
        parent::setUp();
        $this->insertService(status: 'Active');
        $this->linkPortal();
        Capsule::table('tblproducts')->insert([
            'id' => self::PRODUCT_ID,
            'servertype' => 'signnet',
            'configoption1' => 'pkg-1',
            'configoption2' => 'hold',
            'configoption3' => 'never',
            'configoption4' => ProductSettings::USAGE_CHARGED,
        ]);
    }

    protected function chooseUsage(string $setting): void
    {
        Capsule::table('tblproducts')->where('id', self::PRODUCT_ID)->update(['configoption4' => $setting]);
    }

    /**
     * Reads Sign.net, which answers that the portal used these, as if an hour had passed since the last time.
     */
    protected function readUse(int $documents, int $seats = 1): void
    {
        $this->queueUse($documents, $seats);
        $this->letAnHourPass();
        (new UsageReader($this->serverId))->refresh(UsageReader::HOURLY);
        self::assertSame(0, $this->transport->pendingCount(), 'Sign.net was not read.');
    }

    protected function queueUse(int $documents, int $seats = 1): void
    {
        if ($this->transport->requests() === []) {
            $this->queueToken();
        }
        $allocated = [ItemCode::DOCUMENTS => 100, ItemCode::SEATS => 5];
        $this->transport->queueData(R::utilisation(
            [ItemCode::DOCUMENTS => $documents, ItemCode::SEATS => $seats],
            $allocated,
        ));
        $this->transport->queueData(R::quota(allocatedInPeriod: $allocated));
    }

    protected function letAnHourPass(): void
    {
        Cache::forget('usage-read:' . $this->serverId);
    }

    protected static function kept(): ?PortalUse
    {
        return (new UsageRepository())->find(R::TENANT_ID);
    }

    protected static function extraDocuments(): ?int
    {
        return self::kept()?->extra->of(ItemCode::DOCUMENTS);
    }
}
