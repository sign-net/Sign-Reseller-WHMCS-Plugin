<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\RateLimitedException;
use SignNet\ResellerApi\Support\Sleeper;

/**
 * Waits out Sign.net's rate limits while a portal's plan is being changed. The limits last a minute, and
 * giving up halfway would leave the portal without its package or add-ons until somebody ran it again.
 */
final class PatientCalls
{
    private const LONGEST_WAIT_SECONDS = 60;

    private int $waitsLeft = 2;

    public function __construct(private readonly Sleeper $sleeper)
    {
    }

    /**
     * @template T
     *
     * @param \Closure(): T $call
     *
     * @return T
     *
     * @throws ApiException What $call throws; a rate limit only when it lasts longer than is worth waiting for,
     *     or keeps coming back.
     */
    public function make(\Closure $call): mixed
    {
        while (true) {
            try {
                return $call();
            } catch (RateLimitedException $limited) {
                $seconds = $limited->retryAfterSeconds;
                if ($seconds === null || $seconds > self::LONGEST_WAIT_SECONDS || $this->waitsLeft === 0) {
                    throw $limited;
                }
                $this->waitsLeft--;
                $this->sleeper->sleepMilliseconds(($seconds + 1) * 1000);
            }
        }
    }
}
