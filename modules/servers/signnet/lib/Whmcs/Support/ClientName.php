<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Support;

/**
 * What the plugin's pages call a WHMCS client.
 */
final class ClientName
{
    /**
     * @param array<mixed> $client With a companyname, firstname and lastname, HTML-encoded as WHMCS keeps them.
     *
     * @return string Plain text: the company, or else the person.
     */
    public static function of(array $client): string
    {
        $company = Submitted::text($client, 'companyname');

        return $company !== ''
            ? $company
            : trim(Submitted::text($client, 'firstname') . ' ' . Submitted::text($client, 'lastname'));
    }
}
