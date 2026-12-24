<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard;

use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Support\Html;

final class AttentionView
{
    /**
     * @param list<AttentionItem> $items
     * @param bool $isComplete Whether every server's portals were compared with Sign.net.
     */
    public static function render(array $items, bool $isComplete): string
    {
        return match (true) {
            $items !== [] => self::table('What needs attention', $items),
            $isComplete => AdminHtml::alert('success', 'Nothing needs your attention.'),
            default => AdminHtml::alert(
                'info',
                'Only what WHMCS knows was checked, and none of it needs your attention.',
            ),
        };
    }

    /**
     * @param string $heading What each item says of its service.
     * @param list<AttentionItem> $items
     */
    public static function table(string $heading, array $items): string
    {
        return Html::table(
            ['Service', 'Portal', $heading],
            array_map([self::class, 'row'], $items),
            'table table-striped',
        );
    }

    /**
     * @return list<string>
     */
    private static function row(AttentionItem $item): array
    {
        $details = array_map(
            static fn (string $detail): string => '<li>' . Html::escape($detail) . '</li>',
            $item->details,
        );

        return [
            self::service($item),
            Html::escape($item->hostname),
            '<strong>' . Html::escape($item->problem) . '</strong>'
                . ($details === [] ? '' : '<ul>' . implode('', $details) . '</ul>'),
        ];
    }

    private static function service(AttentionItem $item): string
    {
        $url = $item->serviceUrl();
        if ($url !== null) {
            return AdminHtml::link($url, '#' . $item->serviceId);
        }

        return $item->serviceId === null ? '' : Html::escape(sprintf('#%d (deleted)', $item->serviceId));
    }
}
