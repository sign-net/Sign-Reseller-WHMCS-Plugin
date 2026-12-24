<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Catalogue;

use SignNet\Whmcs\Provisioning\ProductSettings;

/**
 * What a new WHMCS product selling a Sign.net package should be, as the administrator chose it.
 */
final class ProductSpec
{
    /**
     * @param int|null $serverGroupId Null to let WHMCS pick the Sign.net server itself.
     * @param int $welcomeEmailId The product welcome email template WHMCS sends once the portal exists.
     */
    public function __construct(
        public readonly int $groupId,
        public readonly string $name,
        public readonly ?int $serverGroupId,
        public readonly ProductSettings $settings,
        public readonly int $welcomeEmailId,
    ) {
    }
}
