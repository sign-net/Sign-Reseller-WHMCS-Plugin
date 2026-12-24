<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Db;

/**
 * What the plugin knows about one WHMCS service's Sign.net private label.
 *
 * Kept in its own table rather than in product custom fields: those belong to
 * the product, so moving a service to another product could lose the link, and
 * they cannot carry a unique tenant id or the provisioning attempt that makes a
 * retried CreateAccount safe.
 */
final class ServiceLink
{
    public const STATE_PENDING = 'pending';
    public const STATE_ACTIVE = 'active';
    public const STATE_SUSPENDED = 'suspended';
    public const STATE_TERMINATED = 'terminated';
    public const STATE_UNLINKED = 'unlinked';

    /** No provisioning call is in doubt. */
    public const ATTEMPT_NONE = 'none';
    /** A provisioning call was sent and its answer never arrived. */
    public const ATTEMPT_UNKNOWN = 'unknown';
    /** The last provisioning call was refused. */
    public const ATTEMPT_FAILED = 'failed';

    public const PACKAGE_NONE = 'none';
    public const PACKAGE_ASSIGNED = 'assigned';
    /** Waiting for an admin to approve going past the reseller's allowance. */
    public const PACKAGE_HELD = 'held';
    public const PACKAGE_FAILED = 'failed';

    /** The order of a link whose service the plugin knows to be deleted: no other service has it. */
    public const ORDER_OF_DELETED_SERVICE = -1;

    /**
     * @param int|null                    $attemptAt When the first of the service's provisioning calls whose answer
     *     never arrived was sent, or the call being sent; null once none is in doubt.
     * @param list<string>                $heldWarnings
     * @param array<string, mixed>|null   $domainSetup The furthest the portal's address has got, as
     *     Provisioning\DomainState keeps it.
     * @param int|null                    $suspendedOutsideAt When the plugin learnt that the portal holds a
     *     suspension WHMCS did not make; null while it holds none. WHMCS never lifts such a suspension
     *     on its own.
     * @param int|null                    $orderId The WHMCS order (tblhosting.orderid) of the service the
     *     link was made for, 0 for a service made without an order. Recorded when the link is first
     *     saved, or by the upgrade for a link saved before; null until then.
     * @param int|null                    $suspendAttemptAt When the first of the service's suspend calls whose
     *     answer never arrived was sent; null once Sign.net answers one. Such a call may have suspended
     *     the portal, so a suspension that began since then can be WHMCS's own.
     * @param int|null                    $whmcsSuspendedAt When the suspension WHMCS's own call made began, in
     *     milliseconds as Sign.net gives it, while the portal holds it; null otherwise, and for a suspension
     *     an earlier version of the plugin recorded.
     * @param array<string, int>|null     $heldExcess How far past the allowance the held plan goes, by item code:
     *     what an approval covers. Null when nothing is held, and for a plan an earlier version held.
     * @param int|null                    $deletionAllowedAt When an administrator last allowed Terminate to delete the
     *     portal, whatever the product's setting says; null once that portal is no longer the service's.
     * @param int|null                    $ownerNotEmailedAt When Sign.net made the portal but could not send its
     *     owner the set-password email; null once it has sent one.
     * @param string|null                 $registeredOn The registration date (YYYY-MM-DD) the service had when the
     *     plugin last read its link; null when it had none, or it is not recorded yet.
     * @param int|null                    $lastAttemptAt When the service's latest provisioning call was sent, or the
     *     latest unanswered one while that may still be running; null before the first, and for calls an earlier
     *     version sent.
     * @param int|null                    $portalDeletedAt When the plugin learnt that the last portal the service had
     *     was deleted; null while it has lost none. What the client asked to cancel before then was that portal.
     */
    public function __construct(
        public readonly int $serviceId,
        public readonly int $serverId,
        public readonly ?string $tenantId = null,
        public readonly string $hostname = '',
        public readonly string $portalName = '',
        public readonly string $ownerEmail = '',
        public readonly string $state = self::STATE_PENDING,
        public readonly string $attemptState = self::ATTEMPT_NONE,
        public readonly ?int $attemptAt = null,
        public readonly string $packageState = self::PACKAGE_NONE,
        public readonly array $heldWarnings = [],
        public readonly ?int $approvedAt = null,
        public readonly ?array $domainSetup = null,
        public readonly ?string $lastError = null,
        public readonly int $createdAt = 0,
        public readonly int $updatedAt = 0,
        public readonly ?int $suspendedOutsideAt = null,
        public readonly ?int $orderId = null,
        public readonly ?int $suspendAttemptAt = null,
        public readonly ?int $whmcsSuspendedAt = null,
        public readonly ?array $heldExcess = null,
        public readonly ?int $deletionAllowedAt = null,
        public readonly ?int $ownerNotEmailedAt = null,
        public readonly ?string $registeredOn = null,
        public readonly ?int $lastAttemptAt = null,
        public readonly ?int $portalDeletedAt = null,
    ) {
    }

    public function isLinked(): bool
    {
        return $this->tenantId !== null;
    }

    /** The link manages a portal that, as far as the plugin knows, has not been deleted. */
    public function isLive(): bool
    {
        return $this->isLinked() && $this->state !== self::STATE_TERMINATED;
    }

    /**
     * Whether the link was made for the service that now has its service id (null when no service has
     * the id). WHMCS can give a deleted service's id to a newer service, and a link the deleted service
     * left is not the newer one's. A link whose order is not recorded yet is taken to be its service's
     * until the upgrade records it.
     */
    public function isFor(?ServiceIdentity $service): bool
    {
        if ($service === null || $this->orderId === null) {
            return true;
        }

        return $this->orderId === $service->orderId && ($this->orderId !== 0 || $this->fitsDateOf($service));
    }

    /**
     * Services made without an order all have order 0, so the day each was registered tells them apart, as
     * far as both days are known. An administrator can change that day, so a service whose Username still
     * names the link's portal is the link's own whatever the day.
     */
    private function fitsDateOf(ServiceIdentity $service): bool
    {
        return $this->registeredOn === null
            || $service->registeredOn === null
            || $this->registeredOn === $service->registeredOn
            || $this->tenantId === $service->username;
    }

    /**
     * Whether the portal's owner is still to be sent the set-password email. Not once WHMCS has ended the service:
     * its portal is to be deleted, so nobody needs to sign in there.
     */
    public function awaitsOwnerInvite(?string $whmcsStatus): bool
    {
        return $this->ownerNotEmailedAt !== null && !in_array($whmcsStatus, WhmcsServices::ENDED_STATUSES, true);
    }

    /** Whether the last change of plan was held or failed, so the portal may lack what its service sells. */
    public function hasUnfinishedPlan(): bool
    {
        return in_array($this->packageState, [self::PACKAGE_HELD, self::PACKAGE_FAILED], true);
    }

    /** The link once Sign.net reports its portal not suspended. */
    public function withoutSuspension(): self
    {
        return $this->with(['state' => self::STATE_ACTIVE, 'suspendedOutsideAt' => null, 'whmcsSuspendedAt' => null]);
    }

    /**
     * The link holding the suspension WHMCS's own call made, which began at $startedAt (milliseconds, as
     * Sign.net gives it; null when it gave none).
     */
    public function withWhmcsSuspension(?int $startedAt): self
    {
        return $this->with([
            'state' => self::STATE_SUSPENDED,
            'suspendedOutsideAt' => null,
            'whmcsSuspendedAt' => $startedAt,
        ]);
    }

    /** The link holding a suspension WHMCS did not make, which WHMCS never lifts on its own. */
    public function withOutsideSuspension(): self
    {
        return $this->with([
            'state' => self::STATE_SUSPENDED,
            'suspendedOutsideAt' => $this->suspendedOutsideAt ?? time(),
            'whmcsSuspendedAt' => null,
        ]);
    }

    /**
     * The link once its portal was deleted. It still names the portal, and keeps what is known of its domain,
     * since a deleted portal keeps an address whose domain was connected.
     */
    public function withDeletedPortal(): self
    {
        return $this->withoutSuspension()->with([
            'state' => self::STATE_TERMINATED,
            'packageState' => self::PACKAGE_NONE,
            'heldWarnings' => [],
            'heldExcess' => null,
            'approvedAt' => null,
            'lastError' => null,
            'suspendAttemptAt' => null,
            'deletionAllowedAt' => null,
            'ownerNotEmailedAt' => null,
            'portalDeletedAt' => time(),
        ]);
    }

    /**
     * The link once its service no longer manages the portal, which itself is left as it is.
     */
    public function unlinked(): self
    {
        return $this->with([
            'tenantId' => null,
            'state' => self::STATE_UNLINKED,
            'attemptState' => self::ATTEMPT_NONE,
            'packageState' => self::PACKAGE_NONE,
            'heldWarnings' => [],
            'heldExcess' => null,
            'approvedAt' => null,
            'lastError' => null,
            'suspendAttemptAt' => null,
            'whmcsSuspendedAt' => null,
            'deletionAllowedAt' => null,
            'ownerNotEmailedAt' => null,
        ]);
    }

    /**
     * The link of a service that is to be given a portal: it names none, not even a deleted one, and it is no
     * longer held. How far a held order went past the allowance is kept, since an approval covers that much.
     */
    public function forNewPortal(): self
    {
        return $this->with([
            'tenantId' => null,
            'state' => self::STATE_PENDING,
            'packageState' => self::PACKAGE_NONE,
            'domainSetup' => null,
            'deletionAllowedAt' => null,
        ]);
    }

    /**
     * Whether the link holds WHMCS's own suspension without knowing when it began, as a link an earlier
     * version of the plugin suspended does.
     */
    public function holdsUnrecordedWhmcsSuspension(): bool
    {
        return $this->state === self::STATE_SUSPENDED
            && $this->suspendedOutsideAt === null
            && $this->whmcsSuspendedAt === null;
    }

    /** @param array<string, mixed> $changes property name => new value */
    public function with(array $changes): self
    {
        $values = array_merge(get_object_vars($this), $changes);

        return new self(...$values);
    }

    /** @return array<string, mixed> */
    public function toRow(): array
    {
        return [
            'service_id' => $this->serviceId,
            'server_id' => $this->serverId,
            'tenant_id' => $this->tenantId,
            'hostname' => $this->hostname,
            'portal_name' => $this->portalName,
            'owner_email' => $this->ownerEmail,
            'state' => $this->state,
            'attempt_state' => $this->attemptState,
            'attempt_at' => $this->attemptAt,
            'package_state' => $this->packageState,
            'held_warnings' => $this->heldWarnings === [] ? null : json_encode($this->heldWarnings),
            'approved_at' => $this->approvedAt,
            'domain_json' => $this->domainSetup === null ? null : json_encode($this->domainSetup),
            'last_error' => $this->lastError,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'suspended_outside_at' => $this->suspendedOutsideAt,
            'order_id' => $this->orderId,
            'suspend_attempt_at' => $this->suspendAttemptAt,
            'whmcs_suspended_at' => $this->whmcsSuspendedAt,
            'held_excess' => $this->heldExcess === null ? null : json_encode($this->heldExcess),
            'deletion_allowed_at' => $this->deletionAllowedAt,
            'owner_not_emailed_at' => $this->ownerNotEmailedAt,
            'registered_on' => $this->registeredOn,
            'last_attempt_at' => $this->lastAttemptAt,
            'portal_deleted_at' => $this->portalDeletedAt,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $link = new self(
            serviceId: (int) $row['service_id'],
            serverId: (int) $row['server_id'],
            tenantId: self::nullableString($row['tenant_id']),
            hostname: (string) $row['hostname'],
            portalName: (string) $row['portal_name'],
            ownerEmail: (string) $row['owner_email'],
            state: (string) $row['state'],
            attemptState: (string) $row['attempt_state'],
            attemptAt: self::nullableInt($row['attempt_at']),
            packageState: (string) $row['package_state'],
            heldWarnings: self::stringList($row['held_warnings']),
            approvedAt: self::nullableInt($row['approved_at']),
            domainSetup: self::jsonObject($row['domain_json']),
            lastError: self::nullableString($row['last_error']),
            createdAt: (int) $row['created_at'],
            updatedAt: (int) $row['updated_at'],
            // Columns added since 1.1 are missing until the plugin's tables are upgraded.
            suspendedOutsideAt: self::nullableInt($row['suspended_outside_at'] ?? null),
            orderId: self::nullableInt($row['order_id'] ?? null),
            suspendAttemptAt: self::nullableInt($row['suspend_attempt_at'] ?? null),
            whmcsSuspendedAt: self::nullableInt($row['whmcs_suspended_at'] ?? null),
            heldExcess: self::intMap($row['held_excess'] ?? null),
            deletionAllowedAt: self::nullableInt($row['deletion_allowed_at'] ?? null),
            ownerNotEmailedAt: self::nullableInt($row['owner_not_emailed_at'] ?? null),
            registeredOn: self::nullableString($row['registered_on'] ?? null),
            lastAttemptAt: self::nullableInt($row['last_attempt_at'] ?? null),
            portalDeletedAt: self::nullableInt($row['portal_deleted_at'] ?? null),
        );

        return $link->isLinked() && $link->awaitsNewPortal() ? $link->forNewPortal() : $link;
    }

    /**
     * Whether a call for a new portal failed or went unanswered since the portal the link names was deleted.
     * Version 1.1.0 kept that portal's id on such a link, and marked it terminated again when Terminate ran
     * after an unanswered call.
     */
    private function awaitsNewPortal(): bool
    {
        return match ($this->state) {
            self::STATE_PENDING => $this->attemptState !== self::ATTEMPT_NONE,
            self::STATE_TERMINATED => $this->attemptState === self::ATTEMPT_UNKNOWN,
            default => false,
        };
    }

    private static function nullableString(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }

    private static function nullableInt(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    /** @return list<string> */
    private static function stringList(mixed $json): array
    {
        $decoded = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($decoded)) {
            return [];
        }

        return array_values(array_map('strval', $decoded));
    }

    /** @return array<string, int>|null */
    private static function intMap(mixed $json): ?array
    {
        $decoded = self::jsonObject($json);

        return $decoded === null ? null : array_map('intval', $decoded);
    }

    /** @return array<string, mixed>|null */
    private static function jsonObject(mixed $json): ?array
    {
        $decoded = is_string($json) ? json_decode($json, true) : null;

        return is_array($decoded) ? $decoded : null;
    }
}
