<?php

declare(strict_types=1);

namespace SignNet\Tests\Support;

use SignNet\ResellerApi\Http\Request;
use SignNet\ResellerApi\Http\Response;
use SignNet\ResellerApi\Http\Transport;

/**
 * Lets something else happen while Sign.net's answer to a call is on its way, such as another of WHMCS's requests
 * running a command on the same service.
 */
final class MeanwhileTransport implements Transport
{
    /**
     * @param string $call The call to wait for ("METHOD /path"), the first time it is made.
     */
    public function __construct(
        private readonly Transport $signNet,
        private readonly string $call,
        private ?\Closure $meanwhile,
    ) {
    }

    public function send(Request $request): Response
    {
        $answer = $this->signNet->send($request);
        if ($this->meanwhile !== null && $request->method . ' ' . $request->target() === $this->call) {
            $meanwhile = $this->meanwhile;
            $this->meanwhile = null;
            $meanwhile();
        }

        return $answer;
    }
}
