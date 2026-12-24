<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Branding;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\ResellerClient;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Support\ErrorText;
use SignNet\Whmcs\Support\Settings;

/**
 * Gives a portal just made the logos of the portal the addon's settings name: it is made with Sign.net's own. An
 * order does not fail for want of a logo, so the activity log says when they could not be copied.
 */
final class StartingLogos
{
    public function __construct(private readonly ResellerClient $client, private readonly Settings $settings)
    {
    }

    /**
     * @param int $clientId Whose service the portal is.
     */
    public function giveTo(ServiceLink $link, int $clientId): void
    {
        $from = $this->settings->logosFrom();
        if ($from === null || $from === $link->hostname) {
            return;
        }
        try {
            $this->client->copyLogos($from, $link->hostname);
        } catch (ApiException $exception) {
            logActivity(sprintf(
                'Sign.net: the portal %s (service #%d) starts with Sign.net\'s own logos, because those of %s could '
                . 'not be copied to it: %s',
                $link->hostname,
                $link->serviceId,
                $from,
                ErrorText::describe($exception),
            ), $clientId);
        }
    }
}
