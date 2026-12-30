<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\AdminRequest;
use SignNet\Whmcs\Admin\Page;
use SignNet\Whmcs\Admin\SignNetServer;

/**
 * The Portals tab: every live portal, the people on one, how one looks, where new owners are told to ask for help,
 * and the import of portals that have no service.
 */
final class PortalsPage implements Page
{
    public const PAGE = 'portals';
    public const PEOPLE = 'people';
    public const BRANDING = 'branding';
    public const SUPPORT = 'support';
    public const IMPORT = 'import';

    /**
     * @param SignNetServer $server Whose support contact is set. A portal is managed on its own service's server.
     */
    public function __construct(private readonly SignNetServer $server)
    {
    }

    public function render(AdminRequest $request): string
    {
        return match ($request->action()) {
            self::SUPPORT => (new SupportContactPage($this->server))->render($request),
            self::IMPORT => (new ImportPage())->render($request),
            self::PEOPLE, self::BRANDING => $this->portal($request),
            default => PortalTable::render($request, (new PortalList())->all()),
        };
    }

    private function portal(AdminRequest $request): string
    {
        $serviceId = (int) $request->query('service');
        $portal = (new PortalList())->find($serviceId);
        if ($portal === null) {
            return AdminHtml::alert('warning', sprintf('Service #%d manages no live portal.', $serviceId))
                . PortalTable::render($request, (new PortalList())->all());
        }
        $page = $request->action() === self::PEOPLE ? new PeoplePage($portal) : new BrandingPage($portal);

        return PortalHeader::render($request, $portal) . $page->render($request);
    }
}
