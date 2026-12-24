<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Module;

use SignNet\ResellerApi\Model\AssignedAddon;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\ResellerApi\Model\TenantStatus;
use SignNet\Whmcs\Admin\CatalogueLabels;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\WhmcsServices;
use SignNet\Whmcs\Provisioning\DomainState;
use SignNet\Whmcs\Provisioning\MissingOwner;
use SignNet\Whmcs\Provisioning\TerminationGuard;
use SignNet\Whmcs\Support\Html;
use SignNet\Whmcs\Usage\UsageReading;

/**
 * The Sign.net fields on a service's admin page (AdminServicesTabFields): what the portal is,
 * what Sign.net says about it now, and anything an administrator needs to act on.
 */
final class AdminTab
{
    /**
     * @param PrivateLabel|null $label Null when the service has no portal, or Sign.net could not be read.
     * @param UsageReading|null $usage Null when what the portal used has not been read yet.
     * @param bool $chargesExtraUse Whether the product counts what goes past the package for charging.
     * @param string|null $error Why Sign.net could not be read.
     * @param string|null $whmcsStatus WHMCS's status for the service.
     * @param string $clientEmail The email address of the service's client.
     *
     * @return array<string, string> Field label => HTML.
     */
    public static function fields(
        ?ServiceLink $link,
        ?PrivateLabel $label,
        ?UsageReading $usage,
        bool $chargesExtraUse,
        ?string $error,
        ?string $whmcsStatus,
        string $clientEmail,
    ): array {
        if ($link === null || !$link->isLinked()) {
            return ['Sign.net portal' => self::notLinked($link)] + self::attention($link, null, $whmcsStatus);
        }
        $fields = ['Sign.net portal' => self::portal($link)];
        if (!$link->isLive()) {
            $fields['Portal status'] = '<span class="label label-default">Deleted</span> The portal was deleted. If '
                . 'its domain was ever connected, its address can never be used again.';

            return $fields + self::attention($link, null, $whmcsStatus);
        }
        if ($label === null) {
            $fields['Portal status'] = '<span class="label label-danger">Unavailable</span> '
                . Html::escape($error ?? '');

            return $fields + self::attention($link, null, $whmcsStatus);
        }

        return $fields + [
            'Portal status' => self::status($label),
            'Owner' => self::owner($label, $clientEmail),
            'Package' => self::package($label),
            'Usage' => UsageField::html(
                $usage,
                $chargesExtraUse && $link->packageState !== ServiceLink::PACKAGE_ASSIGNED,
            ),
            'Portal users' => Html::escape($label->memberCount),
            'Domain' => self::domain($link, $label),
        ] + self::logos($label) + self::attention($link, $label, $whmcsStatus);
    }

    private static function notLinked(?ServiceLink $link): string
    {
        if ($link === null) {
            return 'Not provisioned yet.';
        }
        $text = $link->state === ServiceLink::STATE_UNLINKED
            ? 'Unlinked: this service no longer manages a portal.'
            : 'Not provisioned yet.';

        return Html::escape($link->hostname === '' ? $text : $text . ' Portal address: ' . $link->hostname);
    }

    private static function portal(ServiceLink $link): string
    {
        return sprintf(
            '<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a> · tenant <code>%3$s</code>',
            Html::escape('https://' . $link->hostname),
            Html::escape($link->hostname),
            Html::escape((string) $link->tenantId),
        );
    }

    private static function status(PrivateLabel $label): string
    {
        if (!$label->isSuspended()) {
            return '<span class="label label-success">Active</span>';
        }
        $by = match ($label->suspendedBy) {
            TenantStatus::SUSPENDED_BY_PLATFORM => 'by Sign.net',
            TenantStatus::SUSPENDED_BY_RESELLER => 'by you',
            default => '',
        };
        $since = $label->suspendedAt === null ? '' : ' since ' . gmdate('Y-m-d', intdiv($label->suspendedAt, 1000));
        $onlySignNet = $label->suspendedBy === TenantStatus::SUSPENDED_BY_PLATFORM
            ? ', and only Sign.net can lift it'
            : '';
        $reason = trim((string) $label->suspendReason);

        return '<span class="label label-warning">Suspended</span> '
            . Html::escape(trim($by . $since) . $onlySignNet . ($reason === '' ? '' : '. Reason: ' . $reason));
    }

    /**
     * The owner, who stays the same when WHMCS moves the service to another client or the client's address changes.
     */
    private static function owner(PrivateLabel $label, string $clientEmail): string
    {
        if ($label->owner === null) {
            return 'None. ' . Html::escape(MissingOwner::ADVICE);
        }
        $isTheClient = strcasecmp($label->owner->email, html_entity_decode($clientEmail, ENT_QUOTES)) === 0;

        return Html::escape(sprintf(
            '%s %s <%s>',
            $label->owner->firstName,
            $label->owner->lastName,
            $label->owner->email,
        )) . ($isTheClient ? '' : '<br><span class="text-muted">This is not the client\'s email address. Only the '
            . 'owner can hand the portal to someone else, on the portal\'s Organisation page.</span>');
    }

    private static function package(PrivateLabel $label): string
    {
        $assignment = $label->package;
        if ($assignment === null) {
            return '<span class="label label-danger">None</span> The portal holds no package. Its people cannot '
                . 'make templates until it has one, and what else they use comes straight from your allowance.';
        }
        $parts = [Html::escape(sprintf('%s (%s)', $assignment->name, $assignment->code))];
        if ($assignment->addons !== []) {
            $parts[] = 'Add-ons: ' . Html::escape(implode(', ', array_map(
                static fn (AssignedAddon $addon): string => sprintf('%s × %d', $addon->code, $addon->quantity),
                $assignment->addons,
            )));
        }
        if ($assignment->allocated !== []) {
            $allocated = [];
            foreach ($assignment->allocated as $itemCode => $quantity) {
                // A portal given no notarisations is not barred from them: it notarises from the reseller's pool.
                $allocated[] = $itemCode === ItemCode::NOTARIZATIONS && $quantity === 0
                    ? 'Notarisations from your allowance'
                    : sprintf('%s %d', CatalogueLabels::item($itemCode), $quantity);
            }
            $parts[] = 'Allocated: ' . Html::escape(implode(' · ', $allocated));
        }

        return implode('<br>', $parts);
    }

    /**
     * @return array<string, string> Empty when a logo was uploaded for both places a portal shows one.
     */
    private static function logos(PrivateLabel $label): array
    {
        if ($label->logos === null) {
            return [];
        }
        $places = array_keys(
            ['header' => $label->logos->headerAt, 'sign-in page' => $label->logos->signInAt],
            null,
            true,
        );

        return $places === [] ? [] : [
            'Logos' => '<span class="label label-warning">Not uploaded</span> ' . Html::escape(sprintf(
                'Sign.net has no record of a logo uploaded for the portal\'s %s, so it may show Sign.net\'s own there.',
                implode(' or ', $places),
            )),
        ];
    }

    private static function domain(ServiceLink $link, PrivateLabel $label): string
    {
        $setup = $label->domainSetup;
        if (DomainState::isReady(DomainState::toArray($setup))) {
            return '<span class="label label-success">Live</span>';
        }
        $domain = DomainState::furthest($link->domainSetup, $setup);
        $state = match (true) {
            DomainState::isReady($domain) => '<span class="label label-warning">Live before; Sign.net cannot confirm '
                . 'its DNS right now</span> If the portal does not open, check its DNS records, then use "Retry '
                . 'domain attach".',
            $setup->attached => '<span class="label label-warning">DNS pending</span>',
            default => '<span class="label label-danger">Not attached</span> Use "Retry domain attach".',
        };
        $rows = array_map(
            static fn (array $record): array => [
                Html::escape($record['type']),
                '<code>' . Html::escape($record['name']) . '</code>',
                '<code>' . Html::escape($record['value']) . '</code>',
            ],
            DomainState::records($domain),
        );

        return $state . ($setup->note === null ? '' : ' ' . Html::escape($setup->note))
            . ($rows === [] ? '' : Html::table(['Type', 'Name', 'Value'], $rows));
    }

    /**
     * @return array<string, string>
     */
    private static function attention(?ServiceLink $link, ?PrivateLabel $label, ?string $whmcsStatus): array
    {
        $items = $link === null ? [] : self::recorded($link, $whmcsStatus);
        $mismatch = match (true) {
            $whmcsStatus === null => null,
            $label !== null => self::mismatch($label, $whmcsStatus),
            $link?->state === ServiceLink::STATE_TERMINATED => self::outlivedPortal($whmcsStatus),
            default => null,
        };
        if ($mismatch !== null) {
            $items[] = $mismatch;
        }
        if ($items === []) {
            return [];
        }

        return ['Needs attention' => implode('<br>', array_map(
            static fn (string $item): string => '<span class="text-danger">' . Html::escape($item) . '</span>',
            $items,
        ))];
    }

    /**
     * What WHMCS's own record of the portal says needs attention.
     *
     * @return list<string>
     */
    private static function recorded(ServiceLink $link, ?string $whmcsStatus): array
    {
        $isInDoubt = $link->attemptState === ServiceLink::ATTEMPT_UNKNOWN;
        if (!$link->isLive() && in_array($whmcsStatus, WhmcsServices::ENDED_STATUSES, true)) {
            // Nobody waits for the order any more, so all that matters is a portal it may have made.
            return $isInDoubt ? ['A provisioning call was never answered, so a portal may exist. Run Terminate to '
                . 'look for it: Create would make one if there is none.'] : [];
        }
        $items = [];
        if ($isInDoubt) {
            $items[] = 'A provisioning call was never answered, so a portal may exist. Run Create to find and link it.';
        }
        $allowance = TerminationGuard::allowance($link);
        if ($allowance !== null) {
            $items[] = $allowance;
        }
        if ($link->lastError !== null && ($allowance === null || !TerminationGuard::isRefusal($link->lastError))) {
            $items[] = $link->lastError;
        }
        if ($whmcsStatus === 'Pending' && $link->isLive() && !$link->hasUnfinishedPlan()) {
            $items[] = 'WHMCS shows this service Pending, but the portal is live. Run Create: the portal then gets the '
                . 'package the service sells, and WHMCS activates the service and sends the client its welcome email.';
        }
        if ($link->awaitsOwnerInvite($whmcsStatus)) {
            $items[] = 'The portal was created, but Sign.net could not send its owner the set-password email. Click '
                . '"Resend owner invite".';
        }

        return $items;
    }

    /**
     * A service WHMCS goes on billing although its portal was deleted.
     */
    private static function outlivedPortal(string $whmcsStatus): ?string
    {
        return in_array($whmcsStatus, WhmcsServices::BILLED_STATUSES, true) ? sprintf(
            'WHMCS shows this service %s, but its portal was deleted. Run Create to give the service a new one, or '
            . 'Terminate to end it.',
            $whmcsStatus,
        ) : null;
    }

    private static function mismatch(PrivateLabel $label, string $whmcsStatus): ?string
    {
        return match (true) {
            $whmcsStatus === 'Active' && $label->isSuspended() => 'WHMCS shows this service Active, but the '
                . 'portal is suspended.',
            $whmcsStatus === 'Suspended' && !$label->isSuspended() => 'WHMCS shows this service Suspended, but the '
                . 'portal is active.',
            in_array($whmcsStatus, WhmcsServices::ENDED_STATUSES, true) => sprintf(
                'WHMCS shows this service %s, but the portal still exists.',
                $whmcsStatus,
            ),
            $whmcsStatus === WhmcsServices::COMPLETED => 'WHMCS shows this service Completed, so it will not invoice '
                . 'the client for it again, but the portal still exists and you are still billed for its package.',
            default => null,
        };
    }
}
