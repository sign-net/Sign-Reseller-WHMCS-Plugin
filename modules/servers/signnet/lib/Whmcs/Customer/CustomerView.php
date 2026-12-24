<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Customer;

use SignNet\Whmcs\Support\Notice;

/**
 * What one of the plugin's client-area pages shows.
 */
final class CustomerView
{
    /**
     * @param list<Notice> $notices What to say at the top of the page.
     * @param array<string, mixed> $variables The page's own template variables.
     */
    public function __construct(public readonly array $notices, public readonly array $variables)
    {
    }
}
