<?php

declare(strict_types=1);

namespace WHMCS\User;

/**
 * Someone who signs in to WHMCS's client area. One user may act for several clients.
 */
final class User
{
    public function __construct(public readonly int|string $id)
    {
    }
}
