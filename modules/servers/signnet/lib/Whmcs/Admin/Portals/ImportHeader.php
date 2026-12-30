<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\ResellerApi\Model\PortalOwner;
use SignNet\ResellerApi\Model\PortalUser;
use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\AdminRequest;
use SignNet\Whmcs\Admin\CatalogueLabels;
use SignNet\Whmcs\Admin\SignNetServers;
use SignNet\Whmcs\Support\Html;

/**
 * Which portal is being imported, with what tells whose it is.
 */
final class ImportHeader
{
    private const SUSPENDED = 'The portal is suspended, and importing it leaves it suspended. WHMCS bills the client '
        . 'for it anyway.';

    public static function render(int $serverId, PrivateLabel $portal): string
    {
        $servers = SignNetServers::active();
        $from = count($servers) === 1 ? '' : ' from ' . $servers[$serverId];

        return '<h2>' . Html::escape('Import ' . $portal->primaryHost . $from) . '</h2>'
            . Html::table(['Custom domain', 'Owner', 'People', 'Package', 'Created'], [[
                Html::escape($portal->customDomain ?? 'None'),
                Html::escape(self::owner($portal)),
                Html::escape($portal->memberCount),
                Html::escape(self::package($portal)),
                gmdate('Y-m-d', intdiv($portal->createdAt, 1000)),
            ]])
            . ($portal->isSuspended() ? AdminHtml::alert('warning', self::SUSPENDED) : '');
    }

    /**
     * The page that imports a portal: its client is chosen there first.
     */
    public static function url(AdminRequest $request, int $serverId, string $tenantId): string
    {
        return $request->url(
            PortalsPage::PAGE,
            ['action' => PortalsPage::IMPORT, 'server' => $serverId, 'portal' => $tenantId],
        );
    }

    public static function person(PortalOwner|PortalUser $person): string
    {
        return sprintf('%s %s <%s>', $person->firstName, $person->lastName, $person->email);
    }

    private static function owner(PrivateLabel $portal): string
    {
        return match (true) {
            $portal->owner !== null => self::person($portal->owner),
            $portal->hasNobody() => 'None. Nobody is on this portal yet.',
            default => 'None',
        };
    }

    private static function package(PrivateLabel $portal): string
    {
        if ($portal->package === null) {
            return 'None of your packages';
        }
        $package = sprintf('%s (%s)', $portal->package->name, $portal->package->code);

        return $portal->package->addons === []
            ? $package
            : $package . ', ' . CatalogueLabels::addons($portal->package->addons);
    }
}
