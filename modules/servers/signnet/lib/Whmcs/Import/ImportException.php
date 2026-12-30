<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Import;

/**
 * Why a portal was not imported, in words for the administrator. When WHMCS had made the order by then, it names the
 * order and its service, which are still there, unless the import could not tell which they are.
 */
final class ImportException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $serviceId = null,
        public readonly ?int $orderId = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
