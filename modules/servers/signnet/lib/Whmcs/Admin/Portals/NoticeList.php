<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Support\Html;
use SignNet\Whmcs\Support\Notice;

final class NoticeList
{
    /**
     * @param list<Notice> $notices
     */
    public static function render(array $notices): string
    {
        return implode('', array_map(static fn (Notice $notice): string => AdminHtml::alertHtml(
            $notice->level,
            implode('<br>', array_map([Html::class, 'escape'], $notice->lines)),
        ), $notices));
    }
}
