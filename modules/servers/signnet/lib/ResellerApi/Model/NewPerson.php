<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Model;

/**
 * Someone to add to a private label's portal. Sign.net knows the names of people it has seen on the portal before,
 * so only someone new needs them.
 */
final class NewPerson
{
    public function __construct(
        public readonly string $email,
        public readonly string $firstName = '',
        public readonly string $lastName = '',
        public readonly bool $isAdmin = false,
    ) {
    }

    /**
     * @return array<string, string|bool>
     */
    public function toArray(): array
    {
        return [
            'email' => $this->email,
            'firstName' => $this->firstName,
            'lastName' => $this->lastName,
            'isAdmin' => $this->isAdmin,
        ];
    }
}
