<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Import;

use SignNet\ResellerApi\Model\AssignedAddon;
use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\Whmcs\Catalogue\AddonOption;
use SignNet\Whmcs\Catalogue\ConfigOptionFactory;
use SignNet\Whmcs\Catalogue\PortalFields;
use SignNet\Whmcs\Db\WhmcsServices;
use SignNet\Whmcs\Support\Submitted;

/**
 * What an import asks of WHMCS's API, in the order it is asked.
 */
final class OrderCalls
{
    public function __construct(private readonly ImportOrder $order, private readonly PrivateLabel $portal)
    {
    }

    /**
     * @return array<string, string> The payment methods WHMCS offers: system name => name, in plain text.
     *
     * @throws ImportException
     */
    public static function paymentMethods(): array
    {
        $names = [];
        foreach (WhmcsApi::rows(WhmcsApi::call('GetPaymentMethods'), 'paymentmethods', 'paymentmethod') as $method) {
            $names[Submitted::text($method, 'module')] = Submitted::text($method, 'displayname');
        }

        return $names;
    }

    /**
     * Places the order, which WHMCS leaves pending, without an invoice or an email to the client.
     *
     * @throws ImportException
     */
    public function place(): void
    {
        $productId = $this->order->offer->productId;
        $addressFields = PortalFields::hostFieldIds([$productId])[$productId] ?? [];
        WhmcsApi::call('AddOrder', [
            'clientid' => $this->order->client->id,
            'pid' => [$productId],
            'domain' => [$this->portal->primaryHost],
            'customfields' => [self::packed(array_fill_keys($addressFields, $this->portal->primaryHost))],
            'paymentmethod' => $this->order->paymentMethod,
            'noinvoice' => true,
            'noinvoiceemail' => true,
            'noemail' => true,
        ] + ($this->order->offer->isFree() ? [] : ['billingcycle' => [$this->order->offer->cycle]]));
    }

    /**
     * Gives the service what an order cannot say: its status, its server, the portal's tenant id, the day it is due
     * and the add-ons the portal holds.
     *
     * @throws ImportException
     */
    public function settle(int $serviceId): void
    {
        $dueDate = $this->order->nextDueDate;
        $addons = $this->addonOptions();
        try {
            WhmcsApi::call('UpdateClientProduct', [
                'serviceid' => $serviceId,
                'status' => 'Active',
                'serverid' => $this->order->serverId,
                'serviceusername' => $this->order->tenantId,
                'domain' => $this->portal->primaryHost,
            ]
                + ($dueDate === null ? [] : ['nextduedate' => $dueDate])
                + ($addons === [] ? [] : ['configoptions' => self::packed($addons), 'autorecalc' => true]));
        } finally {
            // Even after an error, because WHMCS may have set the due date all the same and shows no other.
            if ($dueDate !== null) {
                WhmcsServices::setNextInvoiceDate($serviceId, $dueDate);
            }
        }
    }

    /**
     * Accepts the order without running Create, which would ask for a portal, and without a welcome email.
     *
     * @throws ImportException
     */
    public function accept(int $orderId): void
    {
        try {
            WhmcsApi::call('AcceptOrder', ['orderid' => $orderId, 'autosetup' => false, 'sendemail' => false]);
        } catch (ImportException $refusal) {
            // A hook of the reseller's own may have accepted it already.
            if (!self::isAccepted($orderId)) {
                throw $refusal;
            }
        }
    }

    private static function isAccepted(int $orderId): bool
    {
        try {
            $orders = WhmcsApi::rows(WhmcsApi::call('GetOrders', ['id' => $orderId]), 'orders', 'order');
        } catch (ImportException) {
            return false;
        }

        return ($orders[0]['status'] ?? null) === 'Active';
    }

    /**
     * Runs the module's own "Link existing portal".
     *
     * @throws ImportException With what that button would answer, when it fails.
     */
    public function link(int $serviceId): void
    {
        WhmcsApi::call('ModuleCustom', ['serviceid' => $serviceId, 'func_name' => 'linkPortal']);
    }

    /**
     * How the service reads now.
     *
     * @return ServiceTerms|null Null when WHMCS does not say.
     */
    public function terms(int $serviceId): ?ServiceTerms
    {
        try {
            $answer = WhmcsApi::call('GetClientsProducts', ['serviceid' => $serviceId]);
        } catch (\Throwable) {
            return null;
        }
        $service = WhmcsApi::rows($answer, 'products', 'product')[0] ?? null;

        return $service === null ? null : new ServiceTerms(
            Submitted::text($service, 'status'),
            Submitted::text($service, 'billingcycle'),
            Submitted::text($service, 'recurringamount'),
            Submitted::text($service, 'nextduedate'),
        );
    }

    /**
     * The add-ons the portal holds that WHMCS bills nothing for: the product does not sell them, or they have no price
     * in the client's currency for the billing cycle.
     *
     * @return list<AssignedAddon>
     */
    public function unbilledAddons(): array
    {
        $currencyId = $this->order->client->currencyId;
        $cycle = $this->order->offer->cycle;
        $billed = array_filter(
            $this->optionsSold(),
            static fn (AddonOption $option): bool => ConfigOptionFactory::isBilled($option, $currencyId, $cycle),
        );

        return array_values(array_filter(
            $this->portal->package->addons ?? [],
            static fn (AssignedAddon $addon): bool => !isset($billed[strtoupper($addon->code)]),
        ));
    }

    /**
     * The add-ons the portal holds, as far as the product sells them.
     *
     * @return array<int, array{optionid: int, qty: int}> By configurable option, as WHMCS's API takes quantities.
     */
    private function addonOptions(): array
    {
        $sold = $this->optionsSold();
        $held = [];
        foreach ($this->portal->package->addons ?? [] as $addon) {
            $option = $sold[strtoupper($addon->code)] ?? null;
            if ($option !== null) {
                // Sign.net may keep the units of one add-on in several parts.
                $quantity = $addon->quantity + ($held[$option->optionId]['qty'] ?? 0);
                $held[$option->optionId] = ['optionid' => $option->unitId, 'qty' => $quantity];
            }
        }

        return $held;
    }

    /**
     * @return array<array-key, AddonOption> What the product sells add-ons through, by add-on code in upper case.
     */
    private function optionsSold(): array
    {
        return array_filter(
            (new ConfigOptionFactory())->all(),
            fn (AddonOption $option): bool
                => in_array($this->order->offer->productId, $option->linkedProductIds, true),
        );
    }

    /**
     * @param array<int, mixed> $values
     */
    private static function packed(array $values): string
    {
        return base64_encode(serialize($values));
    }
}
