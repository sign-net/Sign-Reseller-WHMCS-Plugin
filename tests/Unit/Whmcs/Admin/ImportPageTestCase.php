<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Admin;

use SignNet\Tests\Support\FakeOrders;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsCatalogueSchema;
use WHMCS\Database\Capsule;

/**
 * The pages that import a portal, with the portal, its client Ada and a product to import it as.
 */
abstract class ImportPageTestCase extends AdminPageTestCase
{
    protected const LIST = ['page' => 'portals', 'action' => 'import'];

    protected FakeOrders $whmcs;
    protected int $productId;
    protected string $dueDate;

    protected function setUp(): void
    {
        parent::setUp();
        Capsule::table('tblclients')->insert([
            'id' => self::CLIENT_ID,
            'firstname' => 'Ada',
            'lastname' => 'Lovelace',
            'companyname' => 'Acme &amp; Co',
            'email' => 'ada@acme.test',
            'defaultgateway' => 'stripe',
        ]);
        $this->productId = WhmcsCatalogueSchema::insertProduct('Team portal', 'signnet', [
            'configoption1' => 'pkg-1',
            'configoption2' => 'hold',
            'configoption3' => 'cancel_requests',
        ]);
        WhmcsCatalogueSchema::insertPrice('product', $this->productId, 1, ['monthly' => '49.00']);
        $this->dueDate = date('Y-m-d', strtotime('+40 days'));
        $this->whmcs = FakeOrders::install();
        $this->queueToken();
    }

    /**
     * @return array<string, string>
     */
    protected function step(?int $clientId = null): array
    {
        return self::LIST + ['server' => (string) $this->serverId, 'portal' => R::TENANT_ID]
            + ($clientId === null ? [] : ['client' => (string) $clientId]);
    }

    /**
     * @return array<string, string>
     */
    protected function form(): array
    {
        return [
            'offer' => $this->productId . ':monthly',
            'next_due_date' => $this->dueDate,
            'payment_method' => 'banktransfer',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function portal(): array
    {
        return R::labelCreatedAt(1_758_000_000);
    }
}
