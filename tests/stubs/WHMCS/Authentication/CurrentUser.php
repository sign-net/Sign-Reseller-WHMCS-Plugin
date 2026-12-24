<?php

declare(strict_types=1);

namespace WHMCS\Authentication;

use SignNet\Tests\Support\WhmcsFake;
use WHMCS\User\Client;
use WHMCS\User\User;

/**
 * Whoever a test signed in to the client area (WhmcsFake::$user, $client and $isMasqueradingAdmin).
 */
final class CurrentUser
{
    public function user(): ?User
    {
        return WhmcsFake::$user;
    }

    public function client(): ?Client
    {
        return WhmcsFake::$client;
    }

    public function isMasqueradingAdmin(): bool
    {
        return WhmcsFake::$isMasqueradingAdmin;
    }
}
