<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Module;

use SignNet\ResellerApi\Model\AssignedAddon;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\Whmcs\Admin\CatalogueLabels;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\WhmcsServices;
use SignNet\Whmcs\Provisioning\DomainState;
use SignNet\Whmcs\Support\Texts;

/**
 * What the customer sees on the service's Overview (templates/overview.tpl): their portal's
 * address and state, the DNS records still to create, and what their package includes.
 */
final class ClientAreaView
{
    public const SETTING_UP = 'setting_up';
    public const NO_PORTAL = 'no_portal';
    public const DNS_PENDING = 'dns_pending';
    public const ACTIVE = 'active';
    public const SUSPENDED = 'suspended';
    public const DELETED = 'deleted';
    public const UNAVAILABLE = 'unavailable';

    private const LABELS = [
        self::SETTING_UP => 'signnet_state_setting_up',
        self::NO_PORTAL => 'signnet_state_no_portal',
        self::DNS_PENDING => 'signnet_state_dns_pending',
        self::ACTIVE => 'signnet_state_active',
        self::SUSPENDED => 'signnet_state_suspended',
        self::DELETED => 'signnet_state_deleted',
        self::UNAVAILABLE => 'signnet_state_unavailable',
    ];

    /**
     * @param PrivateLabel|null $label Null when the service has no portal, or Sign.net could not be read.
     * @param bool $loadFailed Sign.net could not be read.
     * @param string|null $whmcsStatus WHMCS's status for the service.
     *
     * @return array<string, mixed> The template's variables, with none of what a product may add to them.
     */
    public static function variables(
        int $serviceId,
        ?ServiceLink $link,
        ?PrivateLabel $label,
        bool $loadFailed,
        ?string $whmcsStatus,
    ): array {
        $domain = $label === null ? null : DomainState::furthest($link?->domainSetup, $label->domainSetup);
        $state = $label === null
            ? self::stateWithoutLabel($link, $loadFailed, $whmcsStatus)
            : self::stateOf($label, $domain);
        // The link of a service without a portal may still hold the name and address of one it had, or asked for.
        $shown = $state === self::NO_PORTAL ? null : $link;
        $portalUrl = $shown === null || $shown->hostname === '' ? null : 'https://' . $shown->hostname;
        $packageName = $label?->package?->name;
        $texts = Texts::forCustomer();

        return [
            'text' => $texts->all(),
            'state' => $state,
            'stateLabel' => $texts->get(self::LABELS[$state]),
            'portalName' => $shown->portalName ?? '',
            'hostname' => $shown->hostname ?? '',
            'portalUrl' => $portalUrl,
            'organisationUrl' => $portalUrl === null ? null : $portalUrl . '/organisation',
            'showLinks' => $state === self::ACTIVE
                && in_array($whmcsStatus, WhmcsServices::USED_STATUSES, true),
            'packageName' => $packageName,
            'packageTitle' => $texts->get('signnet_package_title', ['package' => (string) $packageName]),
            'addons' => self::addons($label),
            'allocated' => self::allocated($label, $texts),
            'usage' => null,
            'pages' => [],
            'upgradeUrl' => self::upgradeUrl($serviceId),
            'loadFailed' => $loadFailed,
            'checkAgainUrl' => sprintf(
                'clientarea.php?action=productdetails&id=%d&modop=custom&a=checkDomain',
                $serviceId,
            ),
        ] + self::dns($state, $label, $domain);
    }

    /**
     * WHMCS's page for changing the service's product.
     */
    public static function upgradeUrl(int $serviceId): string
    {
        return 'upgrade.php?type=package&id=' . $serviceId;
    }

    /**
     * What to do about the portal's DNS: nothing for one that is live, nor for a suspended one, which cannot be
     * used either way.
     *
     * @param array<string, mixed>|null $domain The furthest the portal's address has got.
     *
     * @return array<string, mixed>
     */
    private static function dns(string $state, ?PrivateLabel $label, ?array $domain): array
    {
        // Live before, and Sign.net does not say so now.
        $isUnconfirmed = $state === self::ACTIVE && $label !== null
            && !DomainState::isReady(DomainState::toArray($label->domainSetup));
        $isOpen = $state === self::DNS_PENDING || $isUnconfirmed;

        return [
            'isDnsUnconfirmed' => $isUnconfirmed,
            'dnsRecords' => $isOpen ? DomainState::records($domain) : [],
            // Until the address is connected there may be no records yet; checking again is what connects it.
            'canCheckAgain' => $isOpen,
        ];
    }

    /**
     * The state of a service whose portal was not read, because it has none or because Sign.net could not answer.
     */
    private static function stateWithoutLabel(?ServiceLink $link, bool $loadFailed, ?string $whmcsStatus): string
    {
        $isEnded = in_array($whmcsStatus, WhmcsServices::ENDED_STATUSES, true);

        return match (true) {
            $link?->state === ServiceLink::STATE_TERMINATED => self::DELETED,
            $link?->state === ServiceLink::STATE_SUSPENDED => self::SUSPENDED,
            // Whether the portal exists is not known, so it is not called one being set up.
            $loadFailed => self::UNAVAILABLE,
            $link?->state === ServiceLink::STATE_UNLINKED || $isEnded => self::NO_PORTAL,
            default => self::SETTING_UP,
        };
    }

    /**
     * @param array<string, mixed>|null $domain The furthest the portal's address has got.
     */
    private static function stateOf(PrivateLabel $label, ?array $domain): string
    {
        if ($label->isSuspended()) {
            return self::SUSPENDED;
        }

        return DomainState::isReady($domain) ? self::ACTIVE : self::DNS_PENDING;
    }

    /**
     * @return list<array{name: string, quantity: int}>
     */
    private static function addons(?PrivateLabel $label): array
    {
        return array_map(
            static fn (AssignedAddon $addon): array => ['name' => $addon->name, 'quantity' => $addon->quantity],
            $label?->package->addons ?? [],
        );
    }

    /**
     * @return list<array{item: string, quantity: int, text: string}>
     */
    private static function allocated(?PrivateLabel $label, Texts $texts): array
    {
        $allocated = [];
        foreach ($label?->package->allocated ?? [] as $itemCode => $quantity) {
            // A portal given no notarisations notarises from the reseller's pool, so it has no limit to show.
            if ($itemCode === ItemCode::NOTARIZATIONS && $quantity === 0) {
                continue;
            }
            $item = CatalogueLabels::item($itemCode, $texts);
            $allocated[] = [
                'item' => $item,
                'quantity' => $quantity,
                'text' => $texts->get('signnet_package_item', ['item' => $item, 'quantity' => $quantity]),
            ];
        }

        return $allocated;
    }
}
