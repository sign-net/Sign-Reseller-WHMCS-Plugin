<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Hooks;

use SignNet\Whmcs\Catalogue\PortalFields;
use SignNet\Whmcs\Catalogue\WhmcsCatalogue;
use SignNet\Whmcs\Db\Rows;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Provisioning\HostnameClaims;
use SignNet\Whmcs\Provisioning\HostnameNormalizer;
use SignNet\Whmcs\Provisioning\InvalidOrderException;
use SignNet\Whmcs\Provisioning\SignNetDomain;
use SignNet\Whmcs\Support\Texts;
use WHMCS\Database\Capsule;
use WHMCS\Product\Product;

/**
 * Stops a checkout (ShoppingCartValidateCheckout) whose Sign.net portals could not be created: an
 * address that is not a hostname, the same address twice in the cart, one under Sign.net's own domain, one
 * that is taken, or a client without the names a portal's owner needs.
 *
 * @phpstan-type CartProduct array{pid: int, domain: string, customfields: array<array-key, mixed>}
 */
final class CartValidator
{
    /**
     * @param mixed $cartProducts The cart's products as WHMCS keeps them in the session: each with
     *     "pid", "domain" and "customfields" (custom field id => value).
     * @param array<string, mixed> $checkout The hook's parameters.
     *
     * @return list<string> Messages for the customer, as HTML.
     */
    public function validate(mixed $cartProducts, array $checkout): array
    {
        $texts = Texts::forCustomer();
        $claims = new HostnameClaims(new ServiceRepository());
        $orders = $this->portalOrders(self::products($cartProducts));
        $errors = $orders === [] || self::isNamed($checkout) ? [] : [$texts->get('signnet_checkout_name_needed')];
        $seen = [];
        foreach ($orders as $order) {
            try {
                $host = HostnameNormalizer::normalize($order['address'], $texts);
            } catch (InvalidOrderException $invalid) {
                $errors[] = $order['product'] . ': ' . $invalid->getMessage();
                continue;
            }
            if (isset($seen[$host])) {
                $errors[] = $texts->get('signnet_checkout_address_twice', ['address' => $host]);
            } elseif (SignNetDomain::covers($host)) {
                $errors[] = $order['product'] . ': ' . $texts->get('signnet_checkout_own_domain');
            } elseif ($claims->isTaken($host)) {
                $errors[] = $texts->get('signnet_checkout_address_taken', ['address' => $host]);
            }
            $seen[$host] = true;
        }

        return array_map([CustomerHtml::class, 'escape'], array_values(array_unique($errors)));
    }

    /**
     * Whether the client has the first and last name a portal's owner needs. Who a client is that only signs in with
     * this checkout is not known yet, so Create checks theirs.
     *
     * @param array<string, mixed> $checkout
     */
    private static function isNamed(array $checkout): bool
    {
        $clientId = $checkout['clientId'] ?? null;
        $client = match (true) {
            is_numeric($clientId) && (int) $clientId > 0 => Rows::first(
                Capsule::table('tblclients')->where('id', (int) $clientId)->select('firstname', 'lastname'),
            ),
            ($checkout['custtype'] ?? null) === 'new' => $checkout,
            default => null,
        };
        if ($client === null) {
            return true;
        }
        $names = array_map(
            static fn (string $field): string => is_string($client[$field] ?? null) ? trim($client[$field]) : '',
            ['firstname', 'lastname'],
        );

        return !in_array('', $names, true);
    }

    /**
     * The cart's Sign.net products, each with the portal address it asks for.
     *
     * @param list<CartProduct> $products
     *
     * @return list<array{product: string, address: string}>
     */
    private function portalOrders(array $products): array
    {
        $productIds = array_column($products, 'pid');
        $names = array_intersect_key(WhmcsCatalogue::signNetProducts(), array_flip($productIds));
        $hostFields = PortalFields::hostFieldIds(array_keys($names));
        $orders = [];
        foreach ($products as $product) {
            if (isset($names[$product['pid']])) {
                $orders[] = [
                    'product' => self::nameInTheirLanguage($product['pid'], $names[$product['pid']]),
                    'address' => self::address($product, $hostFields[$product['pid']] ?? []),
                ];
            }
        }

        return $orders;
    }

    /**
     * WHMCS translates its products' names, so the cart may show another one than it stores.
     */
    private static function nameInTheirLanguage(int $productId, string $storedName): string
    {
        try {
            $name = htmlspecialchars_decode(Product::getProductName($productId), ENT_QUOTES);
        } catch (\Throwable) {
            return $storedName;
        }

        return $name === '' ? $storedName : $name;
    }

    /**
     * The portal address field's value, as the customer typed it before WHMCS encoded it as HTML, or the
     * product's domain when that field is missing or blank. OrderDetails reads it the same way for Create.
     *
     * @param CartProduct $product
     * @param list<int> $hostFieldIds
     */
    private static function address(array $product, array $hostFieldIds): string
    {
        foreach ($hostFieldIds as $fieldId) {
            $value = $product['customfields'][$fieldId] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        return $product['domain'];
    }

    /**
     * @return list<CartProduct>
     */
    private static function products(mixed $cartProducts): array
    {
        $products = [];
        foreach (is_array($cartProducts) ? $cartProducts : [] as $product) {
            if (!is_array($product)) {
                continue;
            }
            $products[] = [
                'pid' => is_numeric($product['pid'] ?? null) ? (int) $product['pid'] : 0,
                'domain' => is_string($product['domain'] ?? null) ? $product['domain'] : '',
                'customfields' => is_array($product['customfields'] ?? null) ? $product['customfields'] : [],
            ];
        }

        return $products;
    }
}
