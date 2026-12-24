<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\AdminRequest;
use SignNet\Whmcs\Admin\Page;

/**
 * The Portals tab: every live portal, and the people on one.
 */
final class PortalsPage implements Page
{
    public const PAGE = 'portals';
    public const PEOPLE = 'people';

    public function render(AdminRequest $request): string
    {
        return $request->action() === self::PEOPLE
            ? $this->portal($request)
            : PortalTable::render($request, (new PortalList())->all());
    }

    private function portal(AdminRequest $request): string
    {
        $serviceId = (int) $request->query('service');
        $portal = (new PortalList())->find($serviceId);
        if ($portal === null) {
            return AdminHtml::alert('warning', sprintf('Service #%d manages no live portal.', $serviceId))
                . PortalTable::render($request, (new PortalList())->all());
        }

        return PortalHeader::render($request, $portal) . (new PeoplePage($portal))->render($request);
    }
}
