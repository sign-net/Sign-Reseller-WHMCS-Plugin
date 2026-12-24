<?php

declare(strict_types=1);

namespace SignNet\Whmcs\People;

use SignNet\ResellerApi\Model\NewPerson;
use SignNet\Whmcs\Support\Notice;

/**
 * What came of a submitted people form.
 */
final class PeopleAnswer
{
    /**
     * @param list<Notice> $notices
     * @param list<NewPerson> $toConfirm A checked list, to be added once whoever pasted it agrees.
     * @param bool $keepsForm Whether the form is shown again as it was filled in.
     */
    public function __construct(
        public readonly array $notices = [],
        public readonly array $toConfirm = [],
        public readonly bool $keepsForm = false,
    ) {
    }
}
