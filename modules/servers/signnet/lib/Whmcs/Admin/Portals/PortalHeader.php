<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\AdminRequest;
use SignNet\Whmcs\Support\Html;

/**
 * Which portal a page is about, and the way to its other pages.
 */
final class PortalHeader
{
    public static function render(AdminRequest $request, ListedPortal $portal): string
    {
        return '<h2>' . Html::escape($portal->link->hostname) . '</h2>'
            . '<p>' . Html::escape($portal->clientName) . ' · '
            . AdminHtml::link(
                AdminHtml::serviceUrl($portal->clientId, $portal->link->serviceId),
                'Service #' . $portal->link->serviceId,
            )
            . ' · ' . AdminHtml::link(self::url($request, $portal, PortalsPage::PEOPLE), 'People')
            . ' · ' . AdminHtml::link(self::url($request, $portal, PortalsPage::BRANDING), 'Colours and logos')
            . ' · ' . AdminHtml::link($request->url(PortalsPage::PAGE), 'All portals') . '</p>';
    }

    /**
     * @param string $action PortalsPage::PEOPLE or PortalsPage::BRANDING.
     */
    public static function url(AdminRequest $request, ListedPortal $portal, string $action): string
    {
        return $request->url(PortalsPage::PAGE, ['action' => $action, 'service' => $portal->link->serviceId]);
    }
}
