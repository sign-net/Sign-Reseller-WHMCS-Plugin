<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Customer;

use WHMCS\Authentication\CurrentUser;

/**
 * Who may manage a client's portal in the client area: the owner of the client's account, a user the owner lets
 * manage its products, and an administrator signed in as the client.
 */
final class CustomerAccess
{
    /** WHMCS's name for the permission to manage a client's products. */
    private const MANAGE_PRODUCTS = 'manageproducts';

    public static function mayManage(int $clientId): bool
    {
        $current = new CurrentUser();
        $client = $current->client();
        if ($client === null || (int) $client->id !== $clientId) {
            return false;
        }
        if ($current->isMasqueradingAdmin()) {
            return true;
        }
        $user = $current->user();

        return $user !== null && ($client->isOwnedBy($user) || self::isAllowed((int) $user->id, $clientId));
    }

    /**
     * WHMCS documents the permission's name, but not where in its answer the user's permissions are, so the name is
     * looked for in all of it.
     */
    private static function isAllowed(int $userId, int $clientId): bool
    {
        $answer = localAPI('GetUserPermissions', ['user_id' => $userId, 'client_id' => $clientId]);
        if (($answer['result'] ?? '') !== 'success') {
            return false;
        }
        $isListed = false;
        array_walk_recursive($answer, static function (mixed $value) use (&$isListed): void {
            $isListed = $isListed
                || (is_string($value) && in_array(self::MANAGE_PRODUCTS, explode(',', $value), true));
        });

        return $isListed;
    }
}
