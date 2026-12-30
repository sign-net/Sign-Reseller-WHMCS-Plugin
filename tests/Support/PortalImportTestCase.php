<?php

declare(strict_types=1);

namespace SignNet\Tests\Support;

use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Import\ClientSearch;
use SignNet\Whmcs\Import\ImportedService;
use SignNet\Whmcs\Import\ImportException;
use SignNet\Whmcs\Import\ImportOrder;
use SignNet\Whmcs\Import\PortalImport;
use SignNet\Whmcs\Import\ProductOffers;
use WHMCS\Database\Capsule;

/**
 * A portal to import for the client Ada, and a product to import it as, on a WHMCS whose API reads and writes the test
 * database.
 */
abstract class PortalImportTestCase extends ModuleTestCase
{
    protected FakeOrders $whmcs;
    protected int $productId;
    protected string $dueDate;

    protected function setUp(): void
    {
        parent::setUp();
        WhmcsCatalogueSchema::create();
        $currencyId = WhmcsCatalogueSchema::insertCurrency('USD', true);
        Capsule::table('tblclients')->insert([
            'id' => self::CLIENT_ID,
            'firstname' => 'Ada',
            'lastname' => 'Lovelace',
            'companyname' => 'Acme',
            'email' => 'ada@acme.test',
            'currency' => $currencyId,
        ]);
        $this->productId = WhmcsCatalogueSchema::insertProduct('Team portal', 'signnet', [
            'configoption1' => 'pkg-1',
            'configoption2' => 'hold',
            'configoption3' => 'cancel_requests',
        ]);
        WhmcsCatalogueSchema::insertPrice('product', $this->productId, $currencyId, ['monthly' => '49.00']);
        $this->dueDate = date('Y-m-d', strtotime('+40 days'));
        $this->whmcs = FakeOrders::install();
        $this->queueToken();
    }

    /**
     * What Sign.net answers a whole import: the portal, then what "Link existing portal" reads.
     *
     * @param array<string, mixed> $overrides
     */
    protected function queuePortal(array $overrides = []): void
    {
        $this->transport->queueData(self::portal($overrides));
        $this->transport->queueData(R::labels([R::TENANT_ID => R::HOST]));
        $this->transport->queueData(self::portal($overrides));
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    protected static function portal(array $overrides = []): array
    {
        return $overrides + R::labelCreatedAt(time() - 86_400 * 400);
    }

    protected function order(
        string $cycle = 'monthly',
        ?string $dueDate = '',
        bool $makesOwner = false,
    ): ImportOrder {
        $client = ClientSearch::byId(self::CLIENT_ID);

        return new ImportOrder(
            $this->serverId,
            R::TENANT_ID,
            $client,
            ProductOffers::forClient($client, 'pkg-1')[$this->productId . ':' . $cycle],
            $dueDate === '' ? $this->dueDate : $dueDate,
            'banktransfer',
            $makesOwner,
        );
    }

    protected function import(?ImportOrder $order = null): ImportedService
    {
        return (new PortalImport(new ServiceRepository()))->run($order ?? $this->order());
    }

    /**
     * @return ImportException Why the import did not finish, which fails the test if it did.
     */
    protected function stopped(): ImportException
    {
        try {
            $this->import();
        } catch (ImportException $stopped) {
            return $stopped;
        }

        self::fail('The import finished.');
    }

    /**
     * @return list<array<string, mixed>> What WHMCS was sent with $command, oldest first.
     */
    protected static function valuesOf(string $command): array
    {
        return array_values(array_map(
            static fn (array $call): array => $call['values'],
            array_filter(WhmcsFake::$apiCalls, static fn (array $call): bool => $call['command'] === $command),
        ));
    }
}
