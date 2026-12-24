<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Db;

/**
 * What tells a WHMCS service from one that had its id before: WHMCS can give a deleted service's id to a
 * newer service.
 */
final class ServiceIdentity
{
    /**
     * @param int $orderId The WHMCS order the service was made by (tblhosting.orderid), 0 for one made without
     *     an order. An administrator's edits of a service never change it, moving the service to another
     *     client included.
     * @param string|null $registeredOn The service's registration date (tblhosting.regdate) as YYYY-MM-DD, null
     *     when it has none. An administrator can change it.
     * @param string $username The service's Username, which the plugin sets to its portal's tenant id.
     */
    public function __construct(
        public readonly int $orderId,
        public readonly ?string $registeredOn,
        public readonly string $username,
    ) {
    }

    /**
     * @param array<string, mixed> $row The service's orderid, regdate and username.
     * @param string $prefix What the row puts before those names.
     */
    public static function fromRow(array $row, string $prefix = ''): self
    {
        $registeredOn = substr((string) ($row[$prefix . 'regdate'] ?? ''), 0, 10);

        return new self(
            (int) ($row[$prefix . 'orderid'] ?? 0),
            in_array($registeredOn, ['', '0000-00-00'], true) ? null : $registeredOn,
            trim((string) ($row[$prefix . 'username'] ?? '')),
        );
    }
}
