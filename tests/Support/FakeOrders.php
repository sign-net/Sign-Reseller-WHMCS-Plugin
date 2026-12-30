<?php

declare(strict_types=1);

namespace SignNet\Tests\Support;

use SignNet\Whmcs\Catalogue\PriceMapper;
use SignNet\Whmcs\Db\Rows;
use WHMCS\Database\Capsule;

/**
 * WHMCS's API for orders and services, as far as an import uses it: it reads and writes the test database. What WHMCS
 * does not document, or is known to get wrong, is a switch.
 */
final class FakeOrders
{
    private const CYCLES = [
        'monthly' => 'Monthly',
        'quarterly' => 'Quarterly',
        'semiannually' => 'Semi-Annually',
        'annually' => 'Annually',
        'biennially' => 'Biennially',
        'triennially' => 'Triennially',
    ];

    /** AddOrder answers success although it made nothing. */
    public bool $makesNothing = false;

    /** AcceptOrder makes the service due on the day of the order again. */
    public bool $acceptingResetsDates = false;

    /** The billing cycle WHMCS puts on the service in place of the one ordered. */
    public ?string $cycleInstead = null;

    /** @var (\Closure(): void)|null What else happens while WHMCS places the order. */
    public ?\Closure $whileOrdering = null;

    /** @var array<int, string> Order id => status. */
    public array $orders = [];

    /** @var array<int, array<int, int>> Service id => configurable option id => quantity. */
    public array $quantities = [];

    public static function install(): self
    {
        require_once dirname(__DIR__, 2) . '/modules/servers/signnet/signnet.php';
        FakeClients::install();
        $orders = new self();
        WhmcsFake::$apiHandlers += [
            'GetPaymentMethods' => static fn (): array => [
                'result' => 'success',
                'totalresults' => 2,
                'paymentmethods' => ['paymentmethod' => [
                    ['module' => 'banktransfer', 'displayname' => 'Bank Transfer'],
                    ['module' => 'stripe', 'displayname' => 'Card'],
                ]],
            ],
            'AddOrder' => static fn (array $values): array => $orders->addOrder($values),
            'UpdateClientProduct' => static fn (array $values): array => $orders->updateClientProduct($values),
            'AcceptOrder' => static fn (array $values): array => $orders->acceptOrder($values),
            'GetOrders' => static fn (array $values): array => ['result' => 'success', 'orders' => ['order' => [
                ['id' => $values['id'], 'status' => $orders->orders[$values['id']]],
            ]]],
            'ModuleCustom' => static fn (array $values): array => $orders->moduleCustom($values),
            'GetClientsProducts' => static fn (array $values): array => $orders->getClientsProducts($values),
        ];

        return $orders;
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function addOrder(array $values): array
    {
        if ($this->whileOrdering !== null) {
            ($this->whileOrdering)();
        }
        if ($this->makesNothing) {
            return ['result' => 'success', 'orderid' => 0];
        }
        $orderId = 500 + count($this->orders);
        $this->orders[$orderId] = 'Pending';
        $cycle = $values['billingcycle'][0] ?? 'free';
        $serviceId = Capsule::table('tblhosting')->insertGetId([
            'userid' => $values['clientid'],
            'orderid' => $orderId,
            'packageid' => $values['pid'][0],
            'domain' => $values['domain'][0],
            'regdate' => date('Y-m-d'),
            'nextduedate' => $cycle === 'free' ? null : date('Y-m-d'),
            'nextinvoicedate' => $cycle === 'free' ? null : date('Y-m-d'),
            'billingcycle' => $this->cycleInstead ?? self::CYCLES[$cycle] ?? 'Free Account',
            'amount' => $this->priceOf((int) $values['pid'][0], $cycle),
            'paymentmethod' => $values['paymentmethod'],
        ]);
        foreach (self::unpacked($values['customfields'][0]) as $fieldId => $value) {
            WhmcsCatalogueSchema::insertCustomFieldValue($fieldId, $serviceId, $value);
        }

        return ['result' => 'success', 'orderid' => $orderId, 'serviceids' => (string) $serviceId];
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function updateClientProduct(array $values): array
    {
        $columns = array_filter([
            'domainstatus' => $values['status'] ?? null,
            'server' => $values['serverid'] ?? null,
            'username' => $values['serviceusername'] ?? null,
            'domain' => $values['domain'] ?? null,
            'nextduedate' => $values['nextduedate'] ?? null,
        ], static fn (mixed $value): bool => $value !== null);
        Capsule::table('tblhosting')->where('id', $values['serviceid'])->update($columns);
        foreach (self::unpacked($values['configoptions'] ?? '') as $optionId => $option) {
            $this->quantities[$values['serviceid']][$optionId] = $option['qty'];
        }
        if (($values['autorecalc'] ?? false) === true) {
            $this->recalculate((int) $values['serviceid']);
        }

        return ['result' => 'success', 'serviceid' => $values['serviceid']];
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function acceptOrder(array $values): array
    {
        if (($this->orders[$values['orderid']] ?? '') !== 'Pending') {
            return ['result' => 'error', 'message' => 'Order ID not found or Status not Pending'];
        }
        $this->orders[$values['orderid']] = 'Active';
        if ($this->acceptingResetsDates) {
            Capsule::table('tblhosting')
                ->where('orderid', $values['orderid'])
                ->update(['nextduedate' => date('Y-m-d'), 'nextinvoicedate' => date('Y-m-d')]);
        }

        return ['result' => 'success'];
    }

    /**
     * Runs the module's real function, with the parameters WHMCS would pass it.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function moduleCustom(array $values): array
    {
        $function = 'signnet_' . $values['func_name'];
        $answer = is_callable($function)
            ? $function($this->params((int) $values['serviceid']))
            : 'Function Not Supported by Module';

        return $answer === 'success' ? ['result' => 'success'] : ['result' => 'error', 'message' => $answer];
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function getClientsProducts(array $values): array
    {
        $services = Rows::all(Capsule::table('tblhosting')->where('id', $values['serviceid']));

        return ['result' => 'success', 'products' => ['product' => array_map(static fn (array $service): array => [
            'id' => $service['id'],
            'status' => $service['domainstatus'],
            'billingcycle' => $service['billingcycle'],
            'recurringamount' => sprintf('%.2F', $service['amount']),
            'nextduedate' => $service['nextduedate'] ?? '0000-00-00',
        ], $services)]];
    }

    /**
     * @return array<string, mixed>
     */
    private function params(int $serviceId): array
    {
        $service = Rows::first(Capsule::table('tblhosting')->where('id', $serviceId)) ?? [];
        $product = Rows::first(Capsule::table('tblproducts')->where('id', $service['packageid'])) ?? [];
        $server = Rows::first(Capsule::table('tblservers')->where('id', $service['server'])) ?? [];
        $client = Rows::first(Capsule::table('tblclients')->where('id', $service['userid'])) ?? [];
        $quantities = [];
        foreach ($this->optionsOf((int) $service['packageid']) as $option) {
            $name = explode('|', (string) $option['optionname'], 2)[0];
            $quantities[$name] = $this->quantities[$serviceId][$option['id']] ?? 0;
        }

        return [
            'serviceid' => $serviceId,
            'userid' => $service['userid'],
            'pid' => $service['packageid'],
            'serverid' => $service['server'],
            'domain' => $service['domain'],
            'username' => $service['username'],
            'serverhostname' => $server['hostname'],
            'serversecure' => true,
            'serverport' => '',
            'serverpassword' => decrypt((string) $server['password']),
            'configoptions' => $quantities,
            'customfields' => [],
            'clientsdetails' => array_map(
                static fn (mixed $value): string => htmlspecialchars_decode((string) $value, ENT_QUOTES),
                $client,
            ),
        ] + array_filter(
            $product,
            static fn (string $column): bool => str_starts_with($column, 'configoption'),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function optionsOf(int $productId): array
    {
        return Rows::all(
            Capsule::table('tblproductconfigoptions')
                ->join('tblproductconfiglinks', 'tblproductconfiglinks.gid', '=', 'tblproductconfigoptions.gid')
                ->where('tblproductconfiglinks.pid', $productId)
                ->select('tblproductconfigoptions.id', 'tblproductconfigoptions.optionname'),
        );
    }

    private function recalculate(int $serviceId): void
    {
        $service = Rows::first(Capsule::table('tblhosting')->where('id', $serviceId)) ?? [];
        $cycle = (string) array_search($service['billingcycle'], self::CYCLES, true);
        $amount = (float) $this->priceOf((int) $service['packageid'], $cycle);
        foreach ($this->quantities[$serviceId] ?? [] as $optionId => $quantity) {
            $unitId = (int) Capsule::table('tblproductconfigoptionssub')->where('configid', $optionId)->value('id');
            $amount += $quantity * (float) self::priceIn('configoptions', $unitId, $cycle);
        }
        Capsule::table('tblhosting')->where('id', $serviceId)->update(['amount' => $amount]);
    }

    private function priceOf(int $productId, string $cycle): string
    {
        return self::priceIn('product', $productId, $cycle);
    }

    private static function priceIn(string $type, int $id, string $cycle): string
    {
        $row = Rows::first(Capsule::table('tblpricing')->where('type', $type)->where('relid', $id));

        return PriceMapper::offered($row ?? [])[$cycle] ?? '0.00';
    }

    /**
     * @return array<int, mixed>
     */
    private static function unpacked(string $values): array
    {
        $unpacked = unserialize((string) base64_decode($values, true), ['allowed_classes' => false]);

        return is_array($unpacked) ? $unpacked : [];
    }
}
