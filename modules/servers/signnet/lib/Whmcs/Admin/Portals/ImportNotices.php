<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\CatalogueLabels;
use SignNet\Whmcs\Import\ImportedService;
use SignNet\Whmcs\Import\ImportException;
use SignNet\Whmcs\Import\ImportOrder;
use SignNet\Whmcs\Support\Html;

/**
 * What came of an import, with a link to the service it made.
 */
final class ImportNotices
{
    private const TERMS_UNKNOWN = 'WHMCS did not say how the service reads now. Check its status, billing cycle, '
        . 'amount and Next Due Date on the service.';
    private const TERMS_DIFFER = 'WHMCS did not keep everything you chose. The service now reads: %s, %s%s. Correct it '
        . 'on the service.';
    private const PLAN_DIFFERS = 'The portal does not hold what the service sells. It keeps what it holds, and extra '
        . 'use is not counted, until you run "Apply plan" on the service. If that cannot be done, the dashboard says '
        . 'why. To keep the portal as it is, first change the service to match, with Auto Recalculate on Save ticked.';
    private const UNBILLED_ADDONS = 'WHMCS bills nothing for these add-ons of the portal, because the product does not '
        . 'sell them or they have no price in %s for this billing cycle: %s. To bill for them, raise Recurring Amount '
        . 'on the service.';

    public static function done(ImportOrder $order, ImportedService $service): string
    {
        $terms = $service->terms;
        $done = [sprintf(
            '%s is imported: service #%d for %s (#%d), on order #%d.',
            $service->hostname,
            $service->serviceId,
            $order->client->name,
            $order->client->id,
            $service->orderId,
        )];
        $toCheck = [];
        if ($terms === null) {
            $toCheck[] = self::TERMS_UNKNOWN;
        } elseif (!$terms->areThoseOf($order)) {
            // WHMCS gives a service it never bills the date 0000-00-00.
            $dueDate = trim($terms->nextDueDate, '0-') === '' ? '' : ', next due on ' . $terms->nextDueDate;
            $toCheck[] = sprintf(self::TERMS_DIFFER, $terms->status, $terms->cycle, $dueDate);
        } elseif ($order->offer->isFree()) {
            $done[] = 'The product is free, so WHMCS never invoices it. It was told to send them no email about this.';
        } else {
            $done[] = sprintf(
                'WHMCS bills them %s %s %s, next due on %s. It invoices that payment as for any service: the import '
                . 'itself asked for no invoice and no email.',
                $terms->amount,
                $order->client->currencyCode,
                strtolower($terms->cycle),
                $terms->nextDueDate,
            );
        }
        if ($service->madeOwner) {
            $done[] = 'The client is now the portal\'s owner. WHMCS\'s activity log says whether Sign.net emailed them '
                . 'a link to set their password.';
        } elseif ($service->ownerEmail !== '') {
            $done[] = sprintf('The portal\'s owner signs in as %s.', $service->ownerEmail);
        }
        if (!$service->portalHoldsWhatItSells) {
            $toCheck[] = self::PLAN_DIFFERS;
        }
        if ($service->unbilledAddons !== []) {
            $toCheck[] = sprintf(
                self::UNBILLED_ADDONS,
                $order->client->currencyCode,
                CatalogueLabels::addons($service->unbilledAddons),
            );
        }

        return self::alert('success', $done, $order->client->id, $service->serviceId)
            . ($toCheck === [] ? '' : self::alert('warning', $toCheck, $order->client->id, $service->serviceId));
    }

    /**
     * @param int $serviceId The service WHMCS had made when the import stopped.
     */
    public static function unfinished(ImportOrder $order, ImportException $stopped, int $serviceId): string
    {
        return self::alert('danger', [
            sprintf(
                'Order #%d and service #%d were made, but the import did not finish: %s',
                $stopped->orderId ?? 0,
                $serviceId,
                $stopped->getMessage(),
            ),
            'Open the service. If it shows a "Portal status", the import did finish. If it does not, cancel the order, '
                . 'then import the portal again. If that stops for the same reason, finish it by hand, as the '
                . 'installation guide says under "Portals you already have".',
            $order->makesOwner
                ? 'Look at the portal\'s people in your Sign.net console too: Sign.net may have made the client its '
                    . 'owner by now, and cancelling does not undo that.'
                : 'The portal stays as it is.',
        ], $order->client->id, $serviceId);
    }

    /**
     * @param list<string> $lines Plain text.
     */
    private static function alert(string $level, array $lines, int $clientId, int $serviceId): string
    {
        return AdminHtml::alertHtml($level, implode('<br>', [
            ...array_map([Html::class, 'escape'], $lines),
            AdminHtml::link(AdminHtml::serviceUrl($clientId, $serviceId), 'Open service #' . $serviceId),
        ]));
    }
}
