<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\AdminRequest;
use SignNet\Whmcs\Support\Html;

/**
 * Which portal a page is about, and the way back to the list.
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
            . ' · ' . AdminHtml::link($request->url(PortalsPage::PAGE), 'All portals') . '</p>';
    }

    public static function peopleUrl(AdminRequest $request, ListedPortal $portal): string
    {
        return $request->url(
            PortalsPage::PAGE,
            ['action' => PortalsPage::PEOPLE, 'service' => $portal->link->serviceId],
        );
    }
}
