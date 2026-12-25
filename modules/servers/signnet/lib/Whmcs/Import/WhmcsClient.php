<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Import;

use SignNet\Whmcs\Support\ClientName;
use SignNet\Whmcs\Support\Submitted;

/**
 * A WHMCS client, as WHMCS's API describes one. All of it is plain text.
 */
final class WhmcsClient
{
    /**
     * @param string $name The company, or else the person.
     * @param string $status Active, Inactive or Closed.
     * @param int $currencyId What WHMCS bills them in. A list of clients does not say, nor what follows here.
     * @param string $paymentMethod The system name of the one they use by default; may be empty.
     * @param list<string> $userEmails The addresses that sign in to WHMCS's client area for them.
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $firstName,
        public readonly string $lastName,
        public readonly string $email,
        public readonly string $status,
        public readonly int $currencyId = 0,
        public readonly string $currencyCode = '',
        public readonly string $paymentMethod = '',
        public readonly array $userEmails = [],
    ) {
    }

    /**
     * @param array<string, mixed> $row A client in the answer of GetClients or GetClientsDetails.
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) ($row['id'] ?? 0),
            ClientName::of($row),
            Submitted::text($row, 'firstname'),
            Submitted::text($row, 'lastname'),
            Submitted::text($row, 'email'),
            Submitted::text($row, 'status'),
            (int) ($row['currency'] ?? 0),
            Submitted::text($row, 'currency_code'),
            Submitted::text($row, 'defaultgateway'),
            array_map(
                static fn (array $user): string => Submitted::text($user, 'email'),
                WhmcsApi::rows($row, 'users', 'user'),
            ),
        );
    }

    /** Whether WHMCS takes no more orders for them. */
    public function isClosed(): bool
    {
        return $this->status === 'Closed';
    }

    /** Whether the address is theirs, or that of someone who signs in to WHMCS for them. */
    public function hasAddress(string $email): bool
    {
        return in_array(
            strtolower($email),
            array_map('strtolower', [$this->email, ...$this->userEmails]),
            true,
        );
    }
}
