<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Model;

use SignNet\ResellerApi\Internal\Payload;

/**
 * What adding one person did.
 */
final class AddedPerson
{
    /** A new account, which is emailed a link to set a password. */
    public const CREATED = 'created';
    /** An outside signer who is now a member, and is emailed the same link. */
    public const PROMOTED = 'promoted';
    /** Someone removed before who has their seat back. Nobody is emailed. */
    public const RESTORED = 'restored';
    /** Someone who has a seat already. Nothing changes. */
    public const ALREADY_SEATED = 'already_seated';
    /** Someone who has a seat already, and is now an administrator too. */
    public const MADE_ADMIN = 'made_admin';

    public const INVALID_EMAIL = 'INVALID_EMAIL';
    public const INVALID_NAME = 'INVALID_NAME';
    public const DUPLICATE_EMAIL = 'DUPLICATE_EMAIL';

    /**
     * @param string|null $outcome One of the outcomes above; null for someone who cannot be added.
     * @param string|null $problem Why they cannot be added; null when they can.
     * @param bool $isEmailed Whether they are emailed a link to set a password.
     */
    public function __construct(
        public readonly string $email,
        public readonly ?string $outcome,
        public readonly ?string $problem,
        public readonly bool $isAdmin,
        public readonly bool $isEmailed,
    ) {
    }

    /**
     * @param array<mixed> $data
     *
     * @throws \UnexpectedValueException When a required field is missing or mistyped.
     */
    public static function fromArray(array $data): self
    {
        $payload = Payload::of($data);

        return new self(
            $payload->string('email'),
            $payload->stringOrNull('outcome'),
            $payload->stringOrNull('problem'),
            $payload->bool('isAdmin'),
            $payload->bool('emailed'),
        );
    }
}
