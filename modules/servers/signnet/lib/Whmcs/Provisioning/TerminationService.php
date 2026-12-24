<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\PrivateLabelGoneException;
use SignNet\ResellerApi\ResellerClient;
use SignNet\Whmcs\Db\OrphanedLinkException;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Support\ErrorText;

/**
 * Deletes a service's portal, when its product or an administrator lets it (TerminationGuard).
 *
 * A service whose provisioning call was never answered may have a portal WHMCS does not know of. Terminate looks
 * for it itself: an administrator told to run Create for that would have Sign.net make the portal, if it had made
 * none, of an order the client has just given up.
 */
final class TerminationService
{
    private readonly PortalDeletion $deletion;

    /**
     * @param \Closure(): ResellerClient $client Makes the API client. It is asked for only once there is a call to
     *     make, so a service without a portal can end after its server record has stopped working.
     */
    public function __construct(
        private readonly \Closure $client,
        private readonly ServiceRepository $links,
    ) {
        $this->deletion = new PortalDeletion($links);
    }

    /**
     * @param array<string, mixed> $params WHMCS module parameters.
     *
     * @return string "success", or what to tell the administrator.
     *
     * @throws OrphanedLinkException
     */
    public function terminate(array $params): string
    {
        return ServiceLock::run((int) $params['serviceid'], function () use ($params): string {
            $link = $this->links->forService((int) $params['serviceid']);
            if ($link !== null && $link->isLive()) {
                return $this->delete($link, $params);
            }

            return $link?->attemptState === ServiceLink::ATTEMPT_UNKNOWN
                ? $this->settleUnanswered($link->forNewPortal(), $params)
                : ProvisionService::SUCCESS;
        });
    }

    /**
     * @param array<string, mixed> $params WHMCS module parameters.
     */
    private function delete(ServiceLink $link, array $params): string
    {
        $refusal = TerminationGuard::refusal($link, ProductSettings::fromParams($params));
        if ($refusal !== null) {
            $this->links->save($link->with(['lastError' => $refusal]));

            return $refusal;
        }
        $clientId = (int) ($params['userid'] ?? 0);
        $client = ($this->client)();
        try {
            $client->deprovisionPrivateLabel((string) $link->tenantId);
        } catch (PrivateLabelGoneException) {
            $this->deletion->record($link, $clientId);

            return ProvisionService::SUCCESS;
        } catch (ApiException $exception) {
            return ErrorText::describe($exception);
        }
        $this->links->saveDeletion($link);
        logActivity(sprintf(
            'Sign.net: portal %s (tenant %s) deleted for service #%d.',
            $link->hostname,
            (string) $link->tenantId,
            $link->serviceId,
        ), $clientId);

        return ProvisionService::SUCCESS;
    }

    /**
     * @param array<string, mixed> $params WHMCS module parameters.
     */
    private function settleUnanswered(ServiceLink $link, array $params): string
    {
        $clientId = (int) ($params['userid'] ?? 0);
        $unanswered = new UnansweredCall(($this->client)(), $this->links);
        try {
            [$found, $portal] = $unanswered->find($link);
        } catch (ApiException $exception) {
            return sprintf(
                'An earlier provisioning call for this service was never answered, so a portal may exist, and looking '
                . 'for it failed. Run Terminate again later to look once more. Details: %s',
                ErrorText::describe($exception),
            );
        }
        if ($portal !== null && $found === UnansweredCall::MADE) {
            return $this->delete($unanswered->adopt($link, $portal, $clientId), $params);
        }
        $doubt = self::doubt($found, $link);
        if ($doubt !== null) {
            return $doubt;
        }
        $this->links->save($link->with([
            'attemptState' => ServiceLink::ATTEMPT_NONE,
            'attemptAt' => null,
            'lastError' => null,
        ]));
        logActivity(sprintf(
            'Sign.net: the unanswered provisioning call of service #%d made no portal, so there was none to delete.',
            $link->serviceId,
        ), $clientId);

        return ProvisionService::SUCCESS;
    }

    /**
     * Why the call may have made a portal after all, or may yet; null when it surely made none.
     *
     * @param string $found What UnansweredCall found on the call's address.
     */
    private static function doubt(string $found, ServiceLink $link): ?string
    {
        return match (true) {
            $found === UnansweredCall::UNSURE => sprintf(
                'An earlier provisioning call for this service was never answered. A portal created on %1$s since may '
                . 'be the one it made, though nothing confirms it. If that portal is this service\'s, link it with '
                . '"Link existing portal", then run Terminate again. If it is not, run Create, which then reports '
                . '%1$s as in use, and Terminate after that.',
                $link->hostname,
            ),
            $found === UnansweredCall::NONE && UnansweredCall::lastMayStillBeRunning($link) => sprintf(
                'An earlier provisioning call for this service was never answered, and it may still make a portal on '
                . '%s. Run Terminate again after %s UTC: it looks for that portal first.',
                $link->hostname,
                gmdate('Y-m-d H:i', UnansweredCall::lastSentAt($link) + UnansweredCall::RUNNING_SECONDS),
            ),
            default => null,
        };
    }
}
