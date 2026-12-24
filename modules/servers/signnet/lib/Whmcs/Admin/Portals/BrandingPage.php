<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\Whmcs\Admin\AdminRequest;
use SignNet\Whmcs\Admin\Page;
use SignNet\Whmcs\Branding\BrandingForm;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Module\PortalCache;
use SignNet\Whmcs\Patience;
use SignNet\Whmcs\Support\ErrorText;
use SignNet\Whmcs\Support\Notice;
use SignNet\Whmcs\Support\Settings;

/**
 * Where an administrator changes a portal's colours and logos.
 */
final class BrandingPage implements Page
{
    public function __construct(private readonly ListedPortal $portal)
    {
    }

    public function render(AdminRequest $request): string
    {
        $notice = $request->isPost() ? $this->submit($request) : null;
        $notices = $notice === null ? [] : [$notice];
        if ($request->isPost()) {
            // The service's page says which logos were uploaded.
            (new PortalCache($this->portal->serverId))->forget((string) $this->portal->link->tenantId);
        }
        try {
            $current = ClientFactory::fromServerId($this->portal->serverId, Patience::Page)
                ->getBranding($this->portal->link->hostname);
        } catch (ApiException $exception) {
            return NoticeList::render([...$notices, Notice::notDone(ErrorText::describe($exception))]);
        }

        return NoticeList::render($notices)
            . BrandingView::render(PortalHeader::url($request, $this->portal, PortalsPage::BRANDING), $current);
    }

    private function submit(AdminRequest $request): ?Notice
    {
        $uploadUrl = Settings::load()->logoUploadUrl();
        $client = ClientFactory::fromServerId($this->portal->serverId, Patience::Command, $uploadUrl);
        try {
            return (new BrandingForm($client, $this->portal->link, $this->portal->clientId))
                ->submit($request->form(), $request->files());
        } catch (ApiException $exception) {
            return Notice::notDone(ErrorText::describe($exception));
        }
    }
}
