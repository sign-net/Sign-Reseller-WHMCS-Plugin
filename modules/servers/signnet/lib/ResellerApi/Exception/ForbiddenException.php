<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Exception;

/**
 * HTTP 403: insufficient_scope when the key lacks the scope a call needs, session_required for a
 * call only a signed-in console admin may make, forbidden when the reseller in the path is not the
 * key's or the target tenant is not one of its own, and, for a key limited to certain addresses,
 * access_denied (no token) or ip_not_allowed (a call) from any other. Also thrown without a network
 * call while minting is paused after an access_denied answer.
 */
final class ForbiddenException extends ApiException
{
}
