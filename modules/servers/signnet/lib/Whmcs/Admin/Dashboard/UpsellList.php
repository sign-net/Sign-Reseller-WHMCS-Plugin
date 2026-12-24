<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard;

use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Whmcs\Admin\CatalogueLabels;
use SignNet\Whmcs\Admin\Portals\ListedPortal;
use SignNet\Whmcs\Admin\Portals\PortalList;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\WhmcsServices;
use SignNet\Whmcs\Usage\UsageReading;

/**
 * The portals that are using up what their package gives, from what the cron last read: customers to offer a bigger
 * package or an add-on.
 */
final class UpsellList
{
    /** @var list<ListedPortal> */
    private readonly array $portals;

    public function __construct()
    {
        $this->portals = array_values(array_filter((new PortalList())->all(), [self::class, 'isUsed']));
    }

    /** How many portals the cron has not read lately, of which nothing can be said. */
    public function notRead(): int
    {
        return count(array_filter(
            $this->portals,
            // One that has just been made is not overdue: the cron reads it on its next run.
            static fn (ListedPortal $portal): bool => UsageReading::isOverdue(
                $portal->use->reading->readAt ?? $portal->link->updatedAt,
            ),
        ));
    }

    /**
     * @return list<AttentionItem>
     */
    public function build(): array
    {
        $items = [];
        foreach ($this->portals as $portal) {
            $reading = $portal->use?->reading;
            $isLow = static fn (string $itemCode): bool => $reading?->isRunningLow($itemCode) ?? false;
            $low = array_values(array_filter(ItemCode::ALL, $isLow));
            if ($reading !== null && $low !== []) {
                $items[] = new AttentionItem(
                    'Running low',
                    array_map(static fn (string $itemCode): string => self::left($reading, $itemCode), $low),
                    $portal->link->serviceId,
                    $portal->clientId,
                    $portal->link->hostname,
                );
            }
        }

        return $items;
    }

    private static function isUsed(ListedPortal $portal): bool
    {
        return $portal->link->state === ServiceLink::STATE_ACTIVE
            && in_array($portal->whmcsStatus, WhmcsServices::USED_STATUSES, true);
    }

    private static function left(UsageReading $reading, string $itemCode): string
    {
        $item = CatalogueLabels::item($itemCode);
        $past = $reading->pastPackage($itemCode);
        $covered = $reading->covered($itemCode);

        return match (true) {
            $past > 0 => sprintf('%s: %d past the %d it can use', $item, $past, $covered),
            in_array($itemCode, UsageReading::USED_UP, true) => sprintf(
                '%s: %d left of %d',
                $item,
                $reading->left($itemCode),
                $covered,
            ),
            default => sprintf('%s: all %d in use', $item, $covered),
        };
    }
}
