<?php

declare(strict_types=1);

namespace SignNet\Whmcs;

/**
 * How long a call to Sign.net may keep whoever asked for it waiting.
 *
 * Someone is waiting for a page, and every page that waits keeps one of the web server's workers
 * busy, so a page gives up soon, and never asks again for what was just too slow. A command gets the
 * time Sign.net may need: one given up too soon may have been carried out all the same.
 */
enum Patience
{
    /** Create, Suspend and the other commands. */
    case Command;

    /**
     * Enough for Sign.net to read one portal, or to attach its address, which takes it up to twenty
     * seconds while its hosting is slow: the service page, and the customer's "Check again".
     */
    case OnePortal;

    /**
     * Every other page, "Test Connection" and the client area: a customer is not kept waiting for a
     * slow portal, whose address and last known state the page shows anyway.
     */
    case Page;

    /**
     * Seconds a whole call may take.
     */
    public function timeout(): int
    {
        return match ($this) {
            self::Command => 30,
            self::OnePortal => 25,
            self::Page => 10,
        };
    }

    /**
     * Seconds of those it may take to connect.
     */
    public function connectTimeout(): int
    {
        return $this === self::Command ? 10 : 5;
    }

    /**
     * Seconds a call may wait before that for the access token another request is fetching.
     */
    public function tokenTimeout(): int
    {
        return $this === self::Command ? 15 : 5;
    }

    /**
     * Whether what took too long may be asked again.
     */
    public function retriesTimeouts(): bool
    {
        return $this === self::Command;
    }
}
