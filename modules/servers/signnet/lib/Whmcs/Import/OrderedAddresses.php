<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Import;

use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\ResellerApi\Model\PrivateLabelSummary;
use SignNet\Whmcs\Catalogue\PortalFields;
use SignNet\Whmcs\Catalogue\WhmcsCatalogue;
use SignNet\Whmcs\Db\Rows;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceIdentity;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Provisioning\InvalidOrderException;
use SignNet\Whmcs\Provisioning\OrderDetails;
use WHMCS\Database\Capsule;

/**
 * The portal addresses that services without a portal are for. An order's is where Create reads it: WHMCS keeps what a
 * customer enters in "Portal address" apart from the service, whose Domain says nothing of it.
 */
final class OrderedAddresses
{
    /**
     * @param array<string, list<int>> $ordered The address an order names now, as Sign.net would store it => the ids of
     *     the services for it.
     * @param array<string, list<int>> $begun The same of an unfinished import, and of a Create that Sign.net never
     *     answered, whatever the order names now.
     */
    private function __construct(private readonly array $ordered, private readonly array $begun)
    {
    }

    public static function read(): self
    {
        $productIds = array_keys(WhmcsCatalogue::signNetProducts());
        $entered = self::entered($productIds);
        $ordered = [];
        $begun = [];
        foreach (self::services($productIds) as $service) {
            $serviceId = (int) $service['hosting_id'];
            $link = $service['service_id'] === null ? null : ServiceLink::fromRow($service);
            if ($link?->isFor(ServiceIdentity::fromRow($service, 'hosting_')) === false) {
                // A deleted service with the same id left it.
                $link = null;
            }
            if ($link?->isLive() === true) {
                continue;
            }
            $address = self::addressOf($entered[$serviceId] ?? [], (string) $service['hosting_domain']);
            if ($address !== null) {
                $ordered[$address][] = $serviceId;
            }
            if ($link !== null && self::mayHaveAPortal($link)) {
                $begun[$link->hostname][] = $serviceId;
            }
        }

        return new self($ordered, $begun);
    }

    /**
     * @return list<int> The ids of the services that are for the portal.
     */
    public function servicesFor(PrivateLabelSummary|PrivateLabel $portal): array
    {
        return array_merge(
            $this->ordered[$portal->primaryHost] ?? [],
            $this->ordered[(string) $portal->customDomain] ?? [],
            // Create makes a portal on the address it was given, so one that only has it as custom domain is another.
            $this->begun[$portal->primaryHost] ?? [],
        );
    }

    /**
     * Whether an import, or a Create that Sign.net never answered, may have got as far as a portal on the link's
     * address.
     */
    private static function mayHaveAPortal(ServiceLink $link): bool
    {
        return $link->attemptState === ServiceLink::ATTEMPT_UNKNOWN || PortalImport::isUnfinished($link);
    }

    /**
     * @param array<string, string> $entered By field name.
     *
     * @return string|null Null when it is left blank, or is not an address a portal can have.
     */
    private static function addressOf(array $entered, string $domain): ?string
    {
        try {
            return OrderDetails::addressFrom(['customfields' => $entered, 'domain' => $domain]);
        } catch (InvalidOrderException) {
            return null;
        }
    }

    /**
     * @param list<int> $productIds
     *
     * @return list<array<string, mixed>> The products' services, each with its link (null columns when it has none).
     */
    private static function services(array $productIds): array
    {
        return Rows::all(
            Capsule::table('tblhosting as hosting')
                ->leftJoin(Schema::SERVICES . ' as links', 'links.service_id', '=', 'hosting.id')
                ->whereIn('hosting.packageid', $productIds)
                ->select(
                    'links.*',
                    'hosting.id as hosting_id',
                    'hosting.domain as hosting_domain',
                    'hosting.orderid as hosting_orderid',
                    'hosting.regdate as hosting_regdate',
                    'hosting.username as hosting_username',
                ),
        );
    }

    /**
     * @param list<int> $productIds
     *
     * @return array<int, array<string, string>> Service id => name of an address field its product has => what is
     *     entered there, unless it is blank.
     */
    private static function entered(array $productIds): array
    {
        $rows = Rows::all(
            Capsule::table('tblcustomfieldsvalues as entries')
                ->join('tblcustomfields as fields', 'fields.id', '=', 'entries.fieldid')
                ->join('tblhosting as hosting', 'hosting.id', '=', 'entries.relid')
                // A service moved to another product may keep what was entered for the first.
                ->whereColumn('fields.relid', 'hosting.packageid')
                ->whereIn('fields.id', array_merge(...array_values(PortalFields::hostFieldIds($productIds))))
                ->orderBy('fields.id')
                ->select('hosting.id', 'fields.fieldname', 'entries.value'),
        );
        $entered = [];
        foreach ($rows as $row) {
            if (trim((string) $row['value']) !== '') {
                $entered[(int) $row['id']][(string) $row['fieldname']] ??= (string) $row['value'];
            }
        }

        return $entered;
    }
}
