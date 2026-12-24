<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Exception;

/**
 * HTTP 404 account_gone: the private label was one of the reseller's and has been deleted. Sign.net never
 * brings one back, so every later call about it is answered the same way.
 */
final class PrivateLabelGoneException extends ApiException
{
}
