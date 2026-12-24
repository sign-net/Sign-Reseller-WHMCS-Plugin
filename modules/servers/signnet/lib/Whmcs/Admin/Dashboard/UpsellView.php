<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard;

use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Support\Html;

final class UpsellView
{
    private const HELP = 'These portals have a fifth or less of their documents or notarisations left, or no free seat '
        . 'or template; a package\'s only seat, which its owner takes, does not count. Offer their customers a bigger '
        . 'package or an add-on.';

    /**
     * @param list<AttentionItem> $portals
     * @param int $notRead How many portals the cron has not read lately.
     */
    public static function render(array $portals, int $notRead): string
    {
        $unknown = $notRead === 0 ? '' : AdminHtml::alert('info', sprintf(
            'Not read in the last 3 hours: %d of your portals. While you have a Sign.net plan, WHMCS\'s cron reads '
                . 'them about once an hour, so check that it is running, and look in the module log.',
            $notRead,
        ));

        return $unknown . match (true) {
            $portals !== [] => '<p>' . Html::escape(self::HELP) . '</p>'
                . AttentionView::table('What is left', $portals),
            $notRead === 0 => '<p>No portal is running low on what its package gives.</p>',
            default => '',
        };
    }
}
