<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\ResellerApi\Model\PortalUser;
use SignNet\ResellerApi\Model\PrivateLabelSummary;
use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\AdminRequest;
use SignNet\Whmcs\Admin\SignNetServer;
use SignNet\Whmcs\Admin\SignNetServers;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Import\PortalServices;
use SignNet\Whmcs\Import\ServiceInTheWay;
use SignNet\Whmcs\Support\ErrorText;
use SignNet\Whmcs\Support\Html;

/**
 * The portals no service manages, on every Sign.net server.
 */
final class ImportTable
{
    private const INTRO = 'These portals are in your Sign.net account, and no service in this WHMCS manages them. '
        . 'Importing one places an order for the client you choose, and links its service to the portal. WHMCS sends '
        . 'the client no invoice and no email for the import itself, and the portal keeps its people, package, colours '
        . 'and address. If another WHMCS uses the same Sign.net account, do not import its portals here.';

    public static function render(AdminRequest $request): string
    {
        $servers = SignNetServers::active();
        $lists = '';
        foreach ($servers as $serverId => $name) {
            $lists .= (count($servers) === 1 ? '' : '<h3>' . Html::escape($name) . '</h3>')
                . self::portalsOn($request, $serverId, $name);
        }

        return '<h2>Import existing portals</h2><p>' . Html::escape(self::INTRO) . '</p>' . $lists . '<p>'
            . AdminHtml::link($request->url(PortalsPage::PAGE), 'Back to the portals', 'btn btn-default') . '</p>';
    }

    private static function portalsOn(AdminRequest $request, int $serverId, string $serverName): string
    {
        try {
            $client = (new SignNetServer($serverId))->pageClient();
            $portals = self::withoutAService($client->listPrivateLabels());
            $owners = $portals === [] ? [] : $client->listOwners();
        } catch (\Exception $error) {
            return AdminHtml::alert('danger', sprintf(
                'The portals on the server %s could not be listed: %s',
                $serverName,
                ErrorText::describe($error),
            ));
        }
        if ($portals === []) {
            return '<p>There is no portal to import.</p>';
        }
        $rows = [];
        foreach ($portals as [$portal, $inTheWay]) {
            $rows[] = [
                ...self::about($portal, $owners[$portal->tenantId] ?? null),
                $inTheWay === null ? self::importLink($request, $serverId, $portal) : self::reason($inTheWay),
            ];
        }

        return '<p>Portals on this list: ' . count($rows) . '.</p>'
            . Html::table(['Portal', 'Owner', 'Package', 'Created', ''], $rows, 'table table-striped');
    }

    /**
     * @param list<PrivateLabelSummary> $portals
     *
     * @return list<array{PrivateLabelSummary, ServiceInTheWay|null}> By address, those no service manages, with the
     *     service that keeps each from being imported.
     */
    private static function withoutAService(array $portals): array
    {
        usort($portals, static fn (PrivateLabelSummary $a, PrivateLabelSummary $b): int
            => strcmp($a->primaryHost, $b->primaryHost));
        $services = new PortalServices(new ServiceRepository());
        $listed = [];
        foreach ($portals as $portal) {
            $inTheWay = $services->inTheWayOf($portal);
            if ($inTheWay?->isManager !== true) {
                $listed[] = [$portal, $inTheWay];
            }
        }

        return $listed;
    }

    /**
     * @return list<string>
     */
    private static function about(PrivateLabelSummary $portal, ?PortalUser $owner): array
    {
        return [
            Html::escape($portal->primaryHost)
                . ($portal->isSuspended() ? ' ' . Html::label('warning', 'Suspended') : '')
                . '<br><small>' . Html::escape($portal->appName) . '</small>'
                . ($portal->customDomain === null
                    ? ''
                    : '<br><small>Custom domain: ' . Html::escape($portal->customDomain) . '</small>'),
            Html::escape($owner === null ? 'None' : ImportHeader::person($owner)),
            Html::escape(self::package($portal)),
            $portal->createdAt === null
                ? ''
                : '<span class="text-nowrap">' . gmdate('Y-m-d', intdiv($portal->createdAt, 1000)) . '</span>',
        ];
    }

    private static function package(PrivateLabelSummary $portal): string
    {
        return match (true) {
            $portal->package !== null => sprintf('%s (%s)', $portal->package->name, $portal->package->code),
            $portal->hasPackage === true => 'A package of another reseller account',
            $portal->hasPackage === false => 'None',
            default => '',
        };
    }

    private static function importLink(AdminRequest $request, int $serverId, PrivateLabelSummary $portal): string
    {
        return AdminHtml::link(
            ImportHeader::url($request, $serverId, $portal->tenantId),
            'Import',
            'btn btn-default btn-sm',
        );
    }

    private static function reason(ServiceInTheWay $inTheWay): string
    {
        // The longest text of the table, with a tenant id in it: neither squeezed to a letter a line nor made wider.
        $style = 'display: inline-block; min-width: 15em; overflow-wrap: anywhere';

        return '<span style="' . $style . '">' . Html::escape($inTheWay->why) . '</span> ' . AdminHtml::link(
            AdminHtml::serviceUrl($inTheWay->clientId, $inTheWay->serviceId),
            'Open service #' . $inTheWay->serviceId,
        );
    }
}
