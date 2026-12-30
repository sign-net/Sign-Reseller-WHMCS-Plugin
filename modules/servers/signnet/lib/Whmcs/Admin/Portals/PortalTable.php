<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\AdminRequest;
use SignNet\Whmcs\Admin\CatalogueLabels;
use SignNet\Whmcs\Support\Html;

/**
 * Every live portal, with what it used of its package when the cron last read it.
 */
final class PortalTable
{
    /**
     * @param list<ListedPortal> $portals
     */
    public static function render(AdminRequest $request, array $portals): string
    {
        $buttons = '<p>' . self::pageButton($request, PortalsPage::SUPPORT, 'Where new owners ask for help')
            . ' ' . self::pageButton($request, PortalsPage::IMPORT, 'Import existing portals') . '</p>';
        if ($portals === []) {
            return $buttons . '<p>No service manages a portal yet.</p>';
        }
        $rows = array_map(static fn (ListedPortal $portal): array => self::row($request, $portal), $portals);

        return $buttons . Html::table(
            ['Portal', 'Client', 'Service', 'Used of its package', ''],
            $rows,
            'table table-striped',
        );
    }

    /**
     * @return list<string>
     */
    private static function row(AdminRequest $request, ListedPortal $portal): array
    {
        return [
            Html::escape($portal->link->hostname)
                . '<br><small>' . Html::escape($portal->link->portalName) . '</small>',
            Html::escape($portal->clientName),
            AdminHtml::link(
                AdminHtml::serviceUrl($portal->clientId, $portal->link->serviceId),
                '#' . $portal->link->serviceId,
            ) . ' ' . Html::escape($portal->whmcsStatus),
            self::used($portal),
            self::button($request, $portal, PortalsPage::PEOPLE, 'People')
                . ' ' . self::button($request, $portal, PortalsPage::BRANDING, 'Colours and logos'),
        ];
    }

    private static function used(ListedPortal $portal): string
    {
        $reading = $portal->use?->reading;
        if ($reading === null) {
            return 'Not read yet';
        }

        $uses = array_map(static function (string $itemCode) use ($reading): string {
            $covered = $reading->covered($itemCode);
            $past = $covered === 0 ? 0 : $reading->pastPackage($itemCode);
            $text = CatalogueLabels::item($itemCode) . ': ' . $reading->used($itemCode)
                . ($covered === 0 ? '' : ' of ' . $covered);

            return Html::escape($text) . match (true) {
                $past > 0 => ' ' . Html::label('danger', sprintf('%d past the package', $past)),
                $reading->isRunningLow($itemCode) => ' ' . Html::label('warning', 'Running low'),
                default => '',
            };
        }, ItemCode::ALL);

        return implode('<br>', $uses) . ($reading->isStale()
            ? sprintf('<br><small>Last read %s UTC</small>', gmdate('Y-m-d H:i', $reading->readAt))
            : '');
    }

    private static function pageButton(AdminRequest $request, string $action, string $label): string
    {
        return AdminHtml::link($request->url(PortalsPage::PAGE, ['action' => $action]), $label, 'btn btn-default');
    }

    private static function button(AdminRequest $request, ListedPortal $portal, string $action, string $label): string
    {
        return AdminHtml::link(PortalHeader::url($request, $portal, $action), $label, 'btn btn-default btn-sm');
    }
}
