<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard;

use SignNet\ResellerApi\Model\PrivateLabelSummary;
use SignNet\Whmcs\Admin\AddonConfig;
use SignNet\Whmcs\Admin\Dashboard\Problems\AddressProblems;
use SignNet\Whmcs\Admin\Dashboard\Problems\DeletedPortalProblems;
use SignNet\Whmcs\Admin\Dashboard\Problems\OrderProblems;
use SignNet\Whmcs\Admin\Dashboard\Problems\OrphanProblems;
use SignNet\Whmcs\Admin\Dashboard\Problems\PlanProblems;
use SignNet\Whmcs\Admin\Dashboard\Problems\ServerPortals;
use SignNet\Whmcs\Admin\Dashboard\Problems\ServiceCase;
use SignNet\Whmcs\Admin\Dashboard\Problems\StatusProblems;
use SignNet\Whmcs\Db\Rows;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceIdentity;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Provisioning\ProductSettings;
use SignNet\Whmcs\Support\Settings;
use SignNet\Whmcs\Version;
use WHMCS\Database\Capsule;

/**
 * What needs an administrator: the problems of each service that has a portal, or was to have one, by theme
 * (the Problems classes), and addon settings new portals ignore.
 */
final class AttentionList
{
    /**
     * @param array<int, list<PrivateLabelSummary>> $labels Sign.net's portals by WHMCS server id. The
     *     portals of a server that is missing here, because it could not be read, are not compared.
     * @param list<string> $invalidSettings As Settings::invalidSettings() names them.
     *
     * @return list<AttentionItem>
     */
    public function build(array $labels, array $invalidSettings): array
    {
        $rows = self::linksWithServices();
        $linkedTenants = array_values(array_filter(array_column($rows, 'tenant_id'), 'is_string'));
        $portals = array_map(
            static fn (array $listed): ServerPortals => new ServerPortals($listed, $linkedTenants),
            $labels,
        );
        $items = [];
        foreach ($rows as $row) {
            array_push($items, ...self::problems(self::serviceCase($row, $portals)));
        }
        foreach ($invalidSettings as $setting) {
            $items[] = self::invalidSetting($setting);
        }

        return $items;
    }

    /**
     * @return list<AttentionItem>
     */
    private static function problems(ServiceCase $case): array
    {
        $state = $case->link->state;

        return match (true) {
            $case->hasLostItsService() => OrphanProblems::of($case),
            $state === ServiceLink::STATE_UNLINKED => [],
            $state === ServiceLink::STATE_TERMINATED, $case->isMissing() => DeletedPortalProblems::of($case),
            default => [
                ...OrderProblems::of($case),
                ...PlanProblems::of($case),
                ...AddressProblems::of($case),
                ...StatusProblems::of($case),
            ],
        };
    }

    private static function invalidSetting(string $setting): AttentionItem
    {
        $expected = match (true) {
            $setting === Settings::LOGOS_FROM => 'the address of a portal, such as sign.example.com',
            array_key_exists($setting, Settings::COLOUR_SETTINGS) => 'a colour (#rrggbb)',
            default => 'a web address (https://…)',
        };

        return new AttentionItem(sprintf('Addon setting "%s" is not valid', AddonConfig::label($setting)), [
            sprintf(
                'It must be %s. It is ignored until it is fixed under System Settings > Addon Modules.',
                $expected,
            ),
        ]);
    }

    /**
     * @param array<string, mixed> $row A row of linksWithServices().
     * @param array<int, ServerPortals> $portals By WHMCS server id.
     */
    private static function serviceCase(array $row, array $portals): ServiceCase
    {
        $link = ServiceLink::fromRow($row);
        $service = ServiceIdentity::fromRow($row, 'hosting_');
        $isItsService = $row['hosting_id'] !== null && $link->isFor($service);
        $isSignNet = $row['product_module'] === Version::MODULE;
        // The server of a newer service with a deleted one's id, or of a service moved to another module's product,
        // says nothing about where the portal is.
        $server = $isItsService && $isSignNet ? (int) $row['hosting_server'] : $link->serverId;

        return new ServiceCase(
            $link,
            $isItsService || $isSignNet ? (int) $row['hosting_userid'] : null,
            (string) $row['hosting_status'],
            $service,
            $isSignNet,
            $isSignNet ? ProductSettings::fromParams($row)->packageId : null,
            $portals[$server] ?? null,
        );
    }

    /**
     * Every portal link with its WHMCS service's client, status, identity and product (null columns when the service
     * is gone).
     *
     * @return list<array<string, mixed>>
     */
    private static function linksWithServices(): array
    {
        return Rows::all(
            Capsule::table(Schema::SERVICES . ' as links')
                ->leftJoin('tblhosting as hosting', 'hosting.id', '=', 'links.service_id')
                ->leftJoin('tblproducts as products', 'products.id', '=', 'hosting.packageid')
                ->select('links.*', 'hosting.id as hosting_id', 'hosting.userid as hosting_userid')
                ->addSelect('hosting.domainstatus as hosting_status', 'hosting.server as hosting_server')
                ->addSelect('hosting.orderid as hosting_orderid', 'hosting.regdate as hosting_regdate')
                ->addSelect('hosting.username as hosting_username')
                ->addSelect('products.servertype as product_module', 'products.configoption1')
                ->orderBy('links.service_id'),
        );
    }
}
