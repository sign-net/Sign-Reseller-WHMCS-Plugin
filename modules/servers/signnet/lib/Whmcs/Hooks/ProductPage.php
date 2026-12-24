<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Hooks;

use SignNet\Whmcs\Db\WhmcsServices;

/**
 * Keeps two things off the customer's page of a portal's service (ClientAreaPageProductDetails) that WHMCS's themes
 * print above the module's own section: the service's Username, where the plugin keeps the portal's tenant id and
 * nobody can sign in with it, and its server, which is Sign.net's API.
 */
final class ProductPage
{
    /**
     * @param array<string, mixed> $vars The page's template variables.
     *
     * @return array<string, mixed> The variables to replace.
     */
    public function variables(array $vars): array
    {
        $serviceId = $vars['id'] ?? null;
        if (!is_numeric($serviceId) || !WhmcsServices::isPortals((int) $serviceId)) {
            return [];
        }

        return ['username' => '', 'serverdata' => []];
    }
}
