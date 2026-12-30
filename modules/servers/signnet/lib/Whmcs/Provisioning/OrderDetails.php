<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\Whmcs\Support\Utf16;

/**
 * What an order says the portal should be: its address and name, its owner, and how many of
 * each add-on the customer chose.
 *
 * The address comes from the product's "Portal address" custom field, or the service's domain
 * when the product has none; add-ons from Quantity configurable options named
 * "addon_<CODE>|<Display name>".
 */
final class OrderDetails
{
    public const HOST_FIELD = 'Portal address';
    public const HOST_FIELD_KEY = 'portal_host';
    public const NAME_FIELD = 'Portal name';
    public const NAME_FIELD_KEY = 'portal_name';
    public const ADDON_OPTION_PREFIX = 'addon_';

    /** Sign.net's limits, in the UTF-16 units its backend counts. */
    private const MAX_NAME_LENGTH = 50;
    private const MAX_PORTAL_NAME_LENGTH = 255;

    public function __construct(
        public readonly string $hostname,
        public readonly string $portalName,
        public readonly string $ownerEmail,
        public readonly string $ownerFirstName,
        public readonly string $ownerLastName,
    ) {
    }

    /**
     * @param array<string, mixed> $params WHMCS module parameters.
     *
     * @throws InvalidOrderException
     */
    public static function fromParams(array $params): self
    {
        $customFields = self::stringMap($params['customfields'] ?? []);
        $client = self::stringMap($params['clientsdetails'] ?? []);

        $hostname = self::addressFrom($params);
        $owner = self::ownerFrom($params);

        return new self(
            $hostname,
            Utf16::truncate(self::firstFilled([
                $customFields[self::NAME_FIELD_KEY] ?? '',
                $customFields[self::NAME_FIELD] ?? '',
                $client['companyname'] ?? '',
                $owner['firstName'] . ' ' . $owner['lastName'],
            ]), self::MAX_PORTAL_NAME_LENGTH),
            $owner['email'],
            $owner['firstName'],
            $owner['lastName'],
        );
    }

    /**
     * The address of the portal an order is for, as Sign.net would store it.
     *
     * @param array<string, mixed> $params WHMCS module parameters.
     *
     * @throws InvalidOrderException
     */
    public static function addressFrom(array $params): string
    {
        $customFields = self::stringMap($params['customfields'] ?? []);

        return HostnameNormalizer::normalize(self::firstFilled([
            $customFields[self::HOST_FIELD_KEY] ?? '',
            $customFields[self::HOST_FIELD] ?? '',
            (string) ($params['domain'] ?? ''),
        ]));
    }

    /**
     * The client, as the owner of their portal.
     *
     * @param array<string, mixed> $params WHMCS module parameters.
     *
     * @return array{email: string, firstName: string, lastName: string}
     *
     * @throws InvalidOrderException
     */
    public static function ownerFrom(array $params): array
    {
        $client = self::stringMap($params['clientsdetails'] ?? []);
        $firstName = self::name($client['firstname'] ?? '', 'first name');
        $lastName = self::name($client['lastname'] ?? '', 'last name');
        $email = trim($client['email'] ?? '');
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidOrderException('The client has no valid email address to own the portal.');
        }

        return ['email' => $email, 'firstName' => $firstName, 'lastName' => $lastName];
    }

    /**
     * The add-on quantities the service's "addon_<CODE>" configurable options hold.
     *
     * @param array<string, mixed> $params WHMCS module parameters.
     *
     * @return array<array-key, int> Add-on code, upper case, => quantity (0 = none).
     */
    public static function addonQuantitiesFrom(array $params): array
    {
        $quantities = [];
        foreach (self::stringMap($params['configoptions'] ?? []) as $name => $value) {
            if (stripos((string) $name, self::ADDON_OPTION_PREFIX) !== 0) {
                continue;
            }
            $code = strtoupper(trim(substr((string) $name, strlen(self::ADDON_OPTION_PREFIX))));
            if ($code !== '') {
                $quantities[$code] = max(0, (int) $value);
            }
        }

        return $quantities;
    }

    private static function name(string $name, string $which): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidOrderException(sprintf('The client has no %s, which the portal owner needs.', $which));
        }

        return Utf16::truncate($name, self::MAX_NAME_LENGTH);
    }

    /**
     * @param list<string> $candidates
     */
    private static function firstFilled(array $candidates): string
    {
        foreach ($candidates as $candidate) {
            if (trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return '';
    }

    /**
     * The scalar values of a parameter group, decoded: WHMCS stores what clients type HTML-encoded,
     * and Sign.net should get "Tom & Jerry", not "Tom &amp; Jerry". Each is named by the part before
     * any "|", which is the part a reseller keeps when they translate a field's name.
     *
     * @return array<array-key, string>
     */
    private static function stringMap(mixed $values): array
    {
        if (!is_array($values)) {
            return [];
        }
        $map = [];
        foreach ($values as $key => $value) {
            if (is_scalar($value)) {
                $name = trim(explode('|', (string) $key, 2)[0]);
                // A product may have a field twice: the first one filled in counts, as at checkout.
                if (trim($map[$name] ?? '') === '') {
                    $map[$name] = html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
            }
        }

        return $map;
    }
}
