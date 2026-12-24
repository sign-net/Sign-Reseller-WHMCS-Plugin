<?php

declare(strict_types=1);

namespace WHMCS\User;

/**
 * A client account, which its owner may let other users act for.
 */
final class Client
{
    public function __construct(public readonly int|string $id, private readonly int $ownerId)
    {
    }

    public function isOwnedBy(User $user): bool
    {
        return $user->id === $this->ownerId;
    }
}
