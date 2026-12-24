<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Module;

use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\AdminRouter;
use SignNet\Whmcs\Admin\Portals\PortalsPage;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Support\Settings;

/**
 * The way from a service's admin page to what the addon's Portals tab manages of its portal.
 */
final class PortalLinks
{
    /**
     * @return array<string, string> Field label => HTML; empty when there is no portal, or no addon to manage it in.
     */
    public static function field(?ServiceLink $link): array
    {
        if ($link === null || !$link->isLive() || !Settings::load()->isAddonActivated()) {
            return [];
        }
        $links = [];
        foreach ([PortalsPage::PEOPLE => 'People', PortalsPage::BRANDING => 'Colours and logos'] as $action => $text) {
            $links[] = AdminHtml::link(
                AdminRouter::URL . '&' . http_build_query(
                    ['page' => PortalsPage::PAGE, 'action' => $action, 'service' => $link->serviceId],
                ),
                $text,
                'btn btn-default btn-sm',
            );
        }

        return ['Manage the portal' => implode(' ', $links)];
    }
}
