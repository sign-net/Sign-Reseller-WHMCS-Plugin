<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\AdminRequest;
use SignNet\Whmcs\Admin\Page;
use SignNet\Whmcs\Admin\SignNetServers;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Db\WhmcsServices;
use SignNet\Whmcs\Import\ClientSearch;
use SignNet\Whmcs\Import\ImportException;
use SignNet\Whmcs\Module\PortalCache;
use SignNet\Whmcs\Patience;
use SignNet\Whmcs\Support\AdminPermission;
use SignNet\Whmcs\Support\ErrorText;

/**
 * Where an administrator turns a portal that has no service into one: the list of such portals, then the portal's
 * client, then how WHMCS bills them. It covers every Sign.net server, as the lists of portals do.
 */
final class ImportPage implements Page
{
    /** As WHMCS names it under Administrator Roles. WHMCS does not say that its API asks for it. */
    private const PERMISSION = 'Add New Order';

    /**
     * @throws ImportException
     */
    public function render(AdminRequest $request): string
    {
        if (!AdminPermission::has(self::PERMISSION)) {
            return AdminHtml::alert('warning', sprintf(
                'Importing a portal places an order, and your administrator role may not add orders. It needs the '
                . 'permission "%s".',
                self::PERMISSION,
            ));
        }
        $serverId = (int) $request->query('server');
        $tenantId = $request->query('portal');
        if ($tenantId === '') {
            return ImportTable::render($request);
        }
        if (
            !isset(SignNetServers::active()[$serverId])
            || preg_match(WhmcsServices::TENANT_ID_PATTERN, $tenantId) !== 1
        ) {
            return AdminHtml::alert('warning', 'That portal is not on the list. Choose one below.')
                . ImportTable::render($request);
        }
        try {
            $portal = (new PortalCache($serverId))->get(
                ClientFactory::fromServerId($serverId, Patience::OnePortal),
                $tenantId,
            );
        } catch (ApiException $error) {
            return self::notRead($request, $error);
        }
        $clientId = (int) $request->query('client');

        return $clientId === 0
            ? ImportHeader::render($serverId, $portal) . ClientPicker::render($request, $serverId, $portal)
            : (new ImportFormPage($serverId, $portal, ClientSearch::byId($clientId)))->render($request);
    }

    private static function notRead(AdminRequest $request, ApiException $error): string
    {
        $why = ErrorText::describe($error);
        if ($request->isPost()) {
            $why = 'No order was placed this time. To send the form again, reload this page. ' . $why;
        }

        return AdminHtml::alert('danger', $why) . '<p>' . AdminHtml::link(
            $request->url(PortalsPage::PAGE, ['action' => PortalsPage::IMPORT]),
            'Choose another portal',
            'btn btn-default',
        ) . '</p>';
    }
}
