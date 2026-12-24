<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Customer;

/**
 * One of the plugin's own pages in the client area, shown in place of the service's Overview.
 */
interface CustomerPage
{
    /**
     * @param CustomerRequest|null $submitted The form to act on; null when none was submitted, or it was refused.
     */
    public function render(?CustomerRequest $submitted): CustomerView;
}
