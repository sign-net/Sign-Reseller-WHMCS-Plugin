<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\ConflictException;
use SignNet\ResellerApi\Exception\ErrorCode;
use SignNet\ResellerApi\Exception\PrivateLabelGoneException;
use SignNet\ResellerApi\Exception\ServerException;
use SignNet\ResellerApi\Exception\TransportException;
use SignNet\ResellerApi\Exception\ValidationException;
use SignNet\ResellerApi\Model\AllocationOutcome;
use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\ResellerApi\Model\ProvisionRequest;
use SignNet\ResellerApi\Model\ProvisionResult;
use SignNet\ResellerApi\Model\Warning;
use SignNet\ResellerApi\ResellerClient;
use SignNet\ResellerApi\Support\Sleeper;
use SignNet\Whmcs\Branding\StartingLogos;
use SignNet\Whmcs\Db\OrphanedLinkException;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Db\WhmcsServices;
use SignNet\Whmcs\Support\ActivityLog;
use SignNet\Whmcs\Support\ErrorText;
use SignNet\Whmcs\Support\Settings;

/**
 * Creates a service's portal and keeps its package and add-ons in step with the service.
 *
 * CreateAccount may run again after any failure, so a run first finishes what an earlier one
 * started: it records the attempt before asking Sign.net to provision, and when the answer is
 * lost it looks for the portal before trying again. Sign.net has no idempotency keys, so a
 * portal on the ordered hostname is adopted only when it fits this service's own unanswered
 * attempt (UnansweredCall).
 */
final class ProvisionService
{
    public const SUCCESS = 'success';

    /** Starts the message of an order held over the allowance, so it stands out in the module queue. */
    public const HELD_PREFIX = '[signnet:held] ';

    private const NO_PACKAGE = 'Choose a Sign.net package in the product\'s Module Settings.';

    private const APPROVAL_LASTS_SECONDS = 300;

    private readonly AddonCatalogue $addons;
    private readonly UnansweredCall $unanswered;
    private readonly HostnameClaims $claims;
    private readonly MissingOwner $missingOwner;
    private readonly PortalDeletion $deletion;
    private readonly StartingLogos $startingLogos;

    public function __construct(
        private readonly ResellerClient $client,
        private readonly ServiceRepository $links,
        private readonly Settings $settings,
        private readonly Sleeper $sleeper,
    ) {
        $this->addons = new AddonCatalogue($client);
        $this->unanswered = new UnansweredCall($client, $links);
        $this->claims = new HostnameClaims($links);
        $this->missingOwner = new MissingOwner($client);
        $this->deletion = new PortalDeletion($links);
        $this->startingLogos = new StartingLogos($client, $settings);
    }

    /**
     * @param array<string, mixed> $params WHMCS module parameters.
     *
     * @return string "success", or what to tell the administrator.
     */
    public function create(array $params): string
    {
        return $this->locked($params, function () use ($params): string {
            $serverId = (int) ($params['serverid'] ?? 0);
            $link = $this->links->forService((int) $params['serviceid'])
                ?? new ServiceLink((int) $params['serviceid'], $serverId);
            $outOfSight = UnansweredCall::whyOutOfSight($link, $serverId, 'Create');
            if ($outOfSight !== null) {
                return $this->fail($link, $outOfSight);
            }
            // The service may have moved to another server since the link was made.
            $link = $link->isLive() ? $link : $link->forNewPortal()->with(['serverId' => $serverId]);
            $product = ProductSettings::fromParams($params);
            if ($product->packageId === null) {
                return $this->fail($link, self::NO_PACKAGE);
            }
            try {
                $order = OrderDetails::fromParams($params);
            } catch (InvalidOrderException $exception) {
                return $this->fail($link, $exception->getMessage());
            }
            if ($link->isLive()) {
                WhmcsServices::showPortal($link);

                return $this->finish($link, $this->plan($product, $params), $product, $params);
            }

            return $this->provision($link, $order, $product, $params);
        });
    }

    /**
     * ChangePackage, and the Apply plan button: brings the portal to the package and add-ons the
     * service now has.
     *
     * @param array<string, mixed> $params WHMCS module parameters.
     */
    public function applyPlan(array $params): string
    {
        return $this->locked($params, function () use ($params): string {
            $link = $this->links->forService((int) $params['serviceid']);
            if ($link === null || !$link->isLinked()) {
                return 'This service has no Sign.net portal yet.';
            }
            if (!$link->isLive()) {
                return PortalDeletion::MESSAGE;
            }
            $product = ProductSettings::fromParams($params);
            if ($product->packageId === null) {
                return $this->fail($link->with(['packageState' => ServiceLink::PACKAGE_FAILED]), self::NO_PACKAGE);
            }

            return $this->finish($link, $this->plan($product, $params), $product, $params);
        });
    }

    /**
     * Lets the service's next run go past the allowance, as far as the figures it was held with. That run
     * uses the approval up, whether it succeeds, fails or is held again, so a later change of plan is never
     * confirmed with it.
     *
     * @return ServiceLink The approved service's link.
     *
     * @throws PlanException
     * @throws OrphanedLinkException
     * @throws ServiceBusyException
     */
    public function approveOverAllowance(int $serviceId): ServiceLink
    {
        return ServiceLock::run($serviceId, function () use ($serviceId): ServiceLink {
            $link = $this->links->forService($serviceId);
            if ($link === null) {
                throw new PlanException('This service has not been provisioned yet, so there is nothing to approve.');
            }

            return $this->links->save($link->with(['approvedAt' => time()]));
        });
    }

    /**
     * @param array<string, mixed> $params
     * @param \Closure(): string $work
     */
    private function locked(array $params, \Closure $work): string
    {
        try {
            return ServiceLock::run((int) $params['serviceid'], $work);
        } catch (InvalidOrderException | PlanException | OrphanedLinkException | ServiceBusyException $exception) {
            return $exception->getMessage();
        } catch (ApiException $exception) {
            return ErrorText::describe($exception);
        }
    }

    /**
     * @param array<string, mixed> $params
     */
    private function provision(
        ServiceLink $link,
        OrderDetails $order,
        ProductSettings $product,
        array $params,
    ): string {
        $inDoubt = $link->attemptState === ServiceLink::ATTEMPT_UNKNOWN;
        if ($inDoubt && $link->hostname !== $order->hostname) {
            $settled = $this->settleBeforeNewAddress($link, $order, $params);
            if ($settled !== null) {
                return $settled;
            }
            // The earlier call made no portal at its own address, so nothing is in doubt any more.
            $link = $link->with(['attemptState' => ServiceLink::ATTEMPT_NONE, 'attemptAt' => null]);
            $inDoubt = false;
        }
        $settled = $inDoubt ? $this->settleUnanswered($link, $product, $params) : null;
        if ($settled !== null) {
            return $settled;
        }
        $link = self::withOrder($link, $order);

        return $this->refusal($link, $order, $product, $params)
            ?? $this->attempt($link, $order, $product, $params, $inDoubt);
    }

    /**
     * Before trying again, looks for the portal the service's unanswered provisioning call made. It
     * is linked with what the call asked for, which is what Sign.net made it with.
     *
     * @param array<string, mixed> $params
     *
     * @return string|null What the run answers; null when the call made no portal, so trying again
     *     is safe.
     */
    private function settleUnanswered(ServiceLink $link, ProductSettings $product, array $params): ?string
    {
        try {
            [$found, $portal] = $this->unanswered->find($link);
        } catch (ApiException $exception) {
            return $this->inDoubt($link, $exception);
        }
        if ($portal !== null && $found === UnansweredCall::MADE) {
            return $this->adoptAndFinish($link, $portal, $product, $params);
        }

        return $found === UnansweredCall::NONE ? null : $this->hostnameTaken($link);
    }

    /**
     * The order now names another address than the unanswered call asked for. A portal that call
     * made is linked rather than left behind, and it keeps its address. The new address is used only
     * once the call surely made none: its address is free and the call has had time to finish, or the
     * portal there is plainly another's.
     *
     * @param array<string, mixed> $params
     *
     * @return string|null What the run answers; null when the call made no portal, so the new
     *     address can be used.
     */
    private function settleBeforeNewAddress(ServiceLink $link, OrderDetails $order, array $params): ?string
    {
        try {
            [$found, $portal] = $this->unanswered->find($link);
        } catch (ApiException $exception) {
            return $this->fail($link, self::earlierCallUnresolved($link, $order) . sprintf(
                'looking for the portal it may have made on %s failed. Run Create again to look once more. '
                . 'Details: %s',
                $link->hostname,
                ErrorText::describe($exception),
            ));
        }
        if ($portal !== null && $found === UnansweredCall::MADE) {
            return $this->giveOwner($link, $portal, $params)
                ?? $this->fail($this->adopt($link, $portal, $params), sprintf(
                    'The portal address was not changed to %1$s. The earlier provisioning call, whose answer never '
                    . 'arrived, made a portal on %2$s, and this service now manages it; the plugin cannot move a '
                    . 'portal to another address. Set the service\'s portal address back to %2$s, then run Create '
                    . 'again to finish.',
                    $order->hostname,
                    $link->hostname,
                ));
        }
        $why = self::whyTheNewAddressWaits($found, $link, $order);

        return $why === null ? null : $this->fail($link, self::earlierCallUnresolved($link, $order) . $why);
    }

    /**
     * Why the new address cannot be used yet, when the earlier call may have made a portal after all;
     * null when it surely made none.
     *
     * @param string $found What UnansweredCall found on the earlier address.
     */
    private static function whyTheNewAddressWaits(string $found, ServiceLink $link, OrderDetails $order): ?string
    {
        return match (true) {
            $found === UnansweredCall::UNSURE => sprintf(
                'a portal created on %1$s since may be the one it made, though nothing confirms it. If that portal '
                . 'is this service\'s, link it with "Link existing portal". If it is not, set the portal address '
                . 'back to %1$s and run Create, which then reports %1$s as in use; %2$s can be used after that.',
                $link->hostname,
                $order->hostname,
            ),
            $found === UnansweredCall::NONE && UnansweredCall::mayStillBeRunning($link) => sprintf(
                'it was sent less than ten minutes ago, so it may still make a portal on %s. Run Create again '
                . 'after %s UTC to look once more.',
                $link->hostname,
                gmdate('Y-m-d H:i', UnansweredCall::mayRunUntil($link)),
            ),
            default => null,
        };
    }

    /**
     * How a message starts that keeps the new address waiting for the earlier call; the reason
     * follows.
     */
    private static function earlierCallUnresolved(ServiceLink $link, OrderDetails $order): string
    {
        return sprintf(
            'Resolve the earlier provisioning call for %s before using %s: its answer never arrived, and ',
            $link->hostname,
            $order->hostname,
        );
    }

    /**
     * Why the order cannot be provisioned now: its hostname is another service's or Sign.net's own, its package
     * or an add-on cannot be sold, or it goes past the allowance and nobody approved that.
     *
     * @param array<string, mixed> $params
     */
    private function refusal(ServiceLink $link, OrderDetails $order, ProductSettings $product, array $params): ?string
    {
        $holder = $this->claims->holder($link);
        if ($holder !== null) {
            return $this->fail(
                $link,
                sprintf('Service #%d already uses %s.', $holder->serviceId, $order->hostname),
            );
        }
        if (SignNetDomain::covers($order->hostname)) {
            return $this->fail($link, ErrorText::forCode(ErrorCode::HOST_UNDER_BASE));
        }
        try {
            $shortfalls = $this->converger($params)
                ->checkOrder($this->plan($product, $params), self::limit($link, $product));
        } catch (PlanException $exception) {
            return $this->fail($link, $exception->getMessage());
        } catch (ApiException $exception) {
            return $this->fail($link, ErrorText::describe($exception));
        }

        return $shortfalls === [] ? null : $this->hold($link, $shortfalls, $params);
    }

    /**
     * Asks Sign.net for the portal, recording the attempt first so a lost answer is looked into
     * on the next run.
     *
     * @param array<string, mixed> $params
     * @param bool $inDoubt An earlier call for this hostname went unanswered. The attempt keeps its
     *     time, so the portal it may have made still fits.
     */
    private function attempt(
        ServiceLink $link,
        OrderDetails $order,
        ProductSettings $product,
        array $params,
        bool $inDoubt,
    ): string {
        $before = $link;
        $link = $this->links->save($link->with([
            'state' => ServiceLink::STATE_PENDING,
            'attemptState' => ServiceLink::ATTEMPT_UNKNOWN,
            'attemptAt' => $inDoubt ? ($link->attemptAt ?? time()) : time(),
            'lastAttemptAt' => time(),
            'lastError' => null,
        ]));
        try {
            $result = $this->client->provisionPrivateLabel($this->request($order, $product));
        } catch (ConflictException $exception) {
            if ($exception->errorCode === ErrorCode::HOST_TAKEN) {
                return $this->onHostnameTaken($link, $product, $params, $inDoubt);
            }

            return $this->fail(self::withRefusedCall($link, $before), ErrorText::describe($exception));
        } catch (TransportException | ServerException $exception) {
            return $this->onLostAnswer($link, $before, $product, $params, $exception);
        } catch (ValidationException $exception) {
            return $this->fail(
                self::withRefusedCall($link, $before),
                $exception->errorCode === ErrorCode::INVALID_REQUEST
                    ? 'Sign.net refused the portal\'s details: check the portal address, the portal name and the '
                        . 'client\'s name and email address.'
                    : ErrorText::describe($exception),
            );
        } catch (ApiException $exception) {
            return $this->fail(self::withRefusedCall($link, $before), ErrorText::describe($exception));
        }

        $link = $this->linkTo($link, $result, $params);
        if ($result->package !== null && $result->package->outcome === AllocationOutcome::FAILED) {
            return $this->fail($link->with(['packageState' => ServiceLink::PACKAGE_FAILED]), sprintf(
                'The portal was created, but without its package. %s Once that is settled, run Create again.',
                ErrorText::forCode((string) $result->package->error),
            ));
        }
        $hasPackage = $result->package?->outcome === AllocationOutcome::ASSIGNED;

        return $this->finish($link, $this->plan($product, $params), $product, $params, $hasPackage);
    }

    /**
     * The link once Sign.net refused the call, or never got it. That settles the order, unless an earlier call may
     * still be making its portal.
     *
     * @param ServiceLink $before The link before the call.
     */
    private static function withRefusedCall(ServiceLink $link, ServiceLink $before): ServiceLink
    {
        $isEarlierOneRunning = $before->attemptState === ServiceLink::ATTEMPT_UNKNOWN
            && UnansweredCall::mayStillBeRunning($before);

        return $link->with($isEarlierOneRunning
            ? ['lastAttemptAt' => $before->lastAttemptAt]
            : ['attemptState' => ServiceLink::ATTEMPT_FAILED]);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function onHostnameTaken(ServiceLink $link, ProductSettings $product, array $params, bool $inDoubt): string
    {
        if (!$inDoubt) {
            return $this->hostnameTaken($link);
        }
        try {
            [$found, $portal] = $this->unanswered->find($link, true);
        } catch (ApiException $exception) {
            return $this->inDoubt($link, $exception);
        }
        if ($portal !== null && $found === UnansweredCall::MADE) {
            return $this->adoptAndFinish($link, $portal, $product, $params);
        }

        return $found === UnansweredCall::NO_OWNER_YET ? $this->ownerStillToCome($link) : $this->hostnameTaken($link);
    }

    /**
     * @param ServiceLink $before The link before the call.
     * @param array<string, mixed> $params
     */
    private function onLostAnswer(
        ServiceLink $link,
        ServiceLink $before,
        ProductSettings $product,
        array $params,
        ApiException $exception,
    ): string {
        if ($exception instanceof TransportException && $exception->requestSent === false) {
            return $this->fail(self::withRefusedCall($link, $before), ErrorText::describe($exception));
        }
        try {
            [$found, $portal] = $this->unanswered->find($link, true);
        } catch (ApiException) {
            return $this->inDoubt($link, $exception);
        }
        if ($portal !== null && $found === UnansweredCall::MADE) {
            return $this->adoptAndFinish($link, $portal, $product, $params);
        }
        if ($found === UnansweredCall::NO_OWNER_YET) {
            return $this->ownerStillToCome($link);
        }
        if ($found !== UnansweredCall::NONE) {
            return $this->hostnameTaken($link);
        }
        // Sign.net itself said that the call failed, with a code, and its list has no such portal, so the call made
        // none. One that timed out, or that a gateway in front of Sign.net gave up on, may still be running there, so
        // it stays in doubt.
        if ($exception instanceof ServerException && $exception->errorCode !== null) {
            $link = self::withRefusedCall($link, $before);
        }

        return $link->attemptState === ServiceLink::ATTEMPT_UNKNOWN
            ? $this->inDoubt($link, $exception)
            : $this->fail($link, sprintf(
                'Sign.net failed while creating the portal, and no portal was made. Running Create again tries '
                . 'again. Details: %s',
                ErrorText::describe($exception),
            ));
    }

    private function inDoubt(ServiceLink $link, ApiException $exception): string
    {
        return $this->fail($link, sprintf(
            'Sign.net did not confirm that the portal was created. Running Create again is safe: it looks for '
            . 'the portal first. Do not change the portal address before it has. Details: %s',
            ErrorText::describe($exception),
        ));
    }

    /**
     * Right after the call, the portal on its address has no owner yet, so it may be another order's
     * portal on the same address, made at the same moment. The call stays in doubt for the next run.
     */
    private function ownerStillToCome(ServiceLink $link): string
    {
        return $this->fail($link, sprintf(
            'Sign.net did not confirm that the portal was created. A portal on %s may be the one this call made, '
            . 'but it has no owner yet, so it cannot be told apart from another order\'s. Run Create again in a '
            . 'minute: it links the portal if its owner has the email address this call gave, or makes the client '
            . 'its owner if it still has none.',
            $link->hostname,
        ));
    }

    /**
     * A portal that is not this service's has the link's hostname, so no attempt can create one there.
     */
    private function hostnameTaken(ServiceLink $link): string
    {
        return $this->fail($link->with(['attemptState' => ServiceLink::ATTEMPT_FAILED]), sprintf(
            '%s is already in use on Sign.net, by a live portal or by a deleted one whose domain was connected. Ask '
            . 'the customer for another portal address, or use "Link existing portal" if a live portal of yours '
            . 'has it. Then run Create again.',
            $link->hostname,
        ));
    }

    /**
     * @param array<string, mixed> $params
     */
    private function adoptAndFinish(
        ServiceLink $link,
        PrivateLabel $portal,
        ProductSettings $product,
        array $params,
    ): string {
        return $this->giveOwner($link, $portal, $params) ?? $this->finish(
            $this->adopt($link, $portal, $params),
            $this->plan($product, $params),
            $product,
            $params,
        );
    }

    /**
     * Makes the client the owner of a portal the unanswered call left without one. While that fails the call
     * stays in doubt, so the next run tries again, knowing the portal by the client's email address should they
     * be on it after all.
     *
     * @param array<string, mixed> $params
     *
     * @return string|null Why it failed; null when the portal has an owner.
     */
    private function giveOwner(ServiceLink $link, PrivateLabel $portal, array $params): ?string
    {
        if ($portal->owner !== null) {
            return null;
        }
        try {
            $this->missingOwner->add($portal, $params);
        } catch (PlanException $exception) {
            return $this->fail(
                $link->with(['ownerEmail' => OrderDetails::ownerFrom($params)['email']]),
                $exception->getMessage(),
            );
        }

        return null;
    }

    /**
     * @param array<string, mixed> $params
     */
    private function adopt(ServiceLink $link, PrivateLabel $portal, array $params): ServiceLink
    {
        $adopted = $this->unanswered->adopt(
            $link->with(['ownerEmail' => $portal->owner->email ?? OrderDetails::ownerFrom($params)['email']]),
            $portal,
            (int) ($params['userid'] ?? 0),
        );
        // The order's first run may have been a while ago: a logo uploaded since then stays.
        if ($portal->logos?->hasAny() !== true) {
            $this->startingLogos->giveTo($adopted, (int) ($params['userid'] ?? 0));
        }

        return $adopted;
    }

    /**
     * @param array<string, mixed> $params
     */
    private function linkTo(ServiceLink $link, ProvisionResult $created, array $params): ServiceLink
    {
        $link = $this->links->save($link->withoutSuspension()->with([
            'tenantId' => $created->tenantId,
            'attemptState' => ServiceLink::ATTEMPT_NONE,
            'attemptAt' => null,
            'domainSetup' => DomainState::toArray($created->domainSetup),
            'lastError' => null,
            'ownerNotEmailedAt' => $created->ownerEmailed ? null : time(),
        ]));
        WhmcsServices::showPortal($link);
        logActivity(sprintf(
            $created->ownerEmailed
                ? 'Sign.net: portal %s created for service #%d.'
                : 'Sign.net: portal %s created for service #%d, but Sign.net could not send its owner the set-password '
                    . 'email. In a few minutes, click "Resend owner invite" on the service.',
            $link->hostname,
            $link->serviceId,
        ), (int) ($params['userid'] ?? 0));
        $this->startingLogos->giveTo($link, (int) ($params['userid'] ?? 0));

        return $link;
    }

    /**
     * Brings a linked portal's package and add-ons to the plan and records how far it got.
     *
     * @param array<string, mixed> $params
     * @param bool|null $hasPackage For a portal just created, whether Sign.net assigned it the plan's package
     *     in the same call; null for one that existed, whose plan is read first.
     */
    private function finish(
        ServiceLink $link,
        DesiredPlan $plan,
        ProductSettings $product,
        array $params,
        ?bool $hasPackage = null,
    ): string {
        $tenantId = (string) $link->tenantId;
        $limit = self::limit($link, $product);
        $converger = $this->converger($params);
        try {
            $result = $hasPackage === null
                ? $converger->converge($tenantId, $plan, $limit)
                : $converger->complete($tenantId, $plan, $hasPackage, $limit);
        } catch (PlanException $exception) {
            return $this->fail($link->with(['packageState' => ServiceLink::PACKAGE_FAILED]), $exception->getMessage());
        } catch (PrivateLabelGoneException) {
            $this->deletion->record($link, (int) ($params['userid'] ?? 0));

            return PortalDeletion::MESSAGE;
        } catch (ApiException $exception) {
            return $this->fail(
                $link->with(['packageState' => ServiceLink::PACKAGE_FAILED]),
                ErrorText::describe($exception),
            );
        }
        if (!$result->isDone) {
            return $this->hold($link, $result->shortfalls, $params, $result->meanwhile);
        }
        $this->links->save($link->with([
            'packageState' => ServiceLink::PACKAGE_ASSIGNED,
            'heldWarnings' => [],
            'heldExcess' => null,
            'approvedAt' => null,
            'lastError' => null,
        ]));

        return self::SUCCESS;
    }

    /**
     * @param list<Warning> $shortfalls
     * @param array<string, mixed> $params
     * @param string|null $meanwhile What the portal holds until then, for one that exists already.
     */
    private function hold(
        ServiceLink $link,
        array $shortfalls,
        array $params,
        ?string $meanwhile = null,
    ): string {
        $message = sprintf(
            'Held: this goes past your Sign.net allowance (%s). Approve it on the service with "Approve '
            . 'over-allowance & retry", or ask Sign.net to raise your allowance.%s',
            Allowance::describe($shortfalls),
            $meanwhile === null ? '' : ' ' . $meanwhile,
        );
        $excess = [];
        foreach ($shortfalls as $shortfall) {
            $excess[$shortfall->itemCode] = $shortfall->excess;
        }
        $this->links->save($link->with([
            'packageState' => ServiceLink::PACKAGE_HELD,
            'heldWarnings' => array_map(
                static fn (Warning $shortfall): string => Allowance::describe([$shortfall]),
                $shortfalls,
            ),
            'heldExcess' => $excess,
            'approvedAt' => null,
            'lastError' => $message,
        ]));
        logActivity(
            rtrim(sprintf('Sign.net: service #%d held over the allowance. %s', $link->serviceId, (string) $meanwhile)),
            (int) ($params['userid'] ?? 0),
        );

        return self::HELD_PREFIX . $message;
    }

    private function fail(ServiceLink $link, string $message): string
    {
        $this->links->save($link->with(['approvedAt' => null, 'lastError' => $message]));

        return $message;
    }

    private function request(OrderDetails $order, ProductSettings $product): ProvisionRequest
    {
        return new ProvisionRequest(
            $order->ownerEmail,
            $order->ownerFirstName,
            $order->ownerLastName,
            $order->hostname,
            $order->portalName,
            $this->settings->branding(),
            $product->packageId,
        );
    }

    /**
     * @param array<string, mixed> $params
     */
    private function converger(array $params): PlanConverger
    {
        return new PlanConverger($this->client, $this->addons, ActivityLog::ofService($params), $this->sleeper);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function plan(ProductSettings $product, array $params): DesiredPlan
    {
        return new DesiredPlan((string) $product->packageId, OrderDetails::addonQuantitiesFrom($params));
    }

    /**
     * How far past the allowance this run may go: as far as it takes when the product says so, and otherwise
     * no further than an administrator approved. A run held by a version of the plugin that did not record
     * how far it would go was approved whatever that is.
     */
    private static function limit(ServiceLink $link, ProductSettings $product): OverAllowance
    {
        return match (true) {
            $product->confirmsOverAllowance() => OverAllowance::any(),
            !self::isFreshlyApproved($link) => OverAllowance::none(),
            $link->heldExcess === null && $link->heldWarnings !== [] => OverAllowance::any(),
            default => OverAllowance::upTo($link->heldExcess ?? []),
        };
    }

    /**
     * An approval is for the run its button starts straight away. A run that ends before it reaches the
     * plan (the lock is busy, the order cannot be read) leaves the approval on the link, so one older
     * than that run could take is not honoured by a later change of plan.
     */
    private static function isFreshlyApproved(ServiceLink $link): bool
    {
        return $link->approvedAt !== null && time() - $link->approvedAt < self::APPROVAL_LASTS_SECONDS;
    }

    private static function withOrder(ServiceLink $link, OrderDetails $order): ServiceLink
    {
        return $link->with([
            'hostname' => $order->hostname,
            'portalName' => $order->portalName,
            'ownerEmail' => $order->ownerEmail,
        ]);
    }
}
