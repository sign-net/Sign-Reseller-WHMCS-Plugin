<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Model;

use SignNet\ResellerApi\Internal\Payload;

final class AddUserResult
{
    /**
     * @param bool $created False when a user with that email already existed and was reused.
     * @param string|null $outcome "created", "promoted" (they could only sign documents until now),
     *     "restored" (they had been removed), "already_seated" or "made_admin"; null when the answer
     *     leaves it out.
     * @param bool|null $emailed Whether they are sent an email to set their password with; null when
     *     the answer leaves it out.
     */
    public function __construct(
        public readonly string $userId,
        public readonly bool $created,
        public readonly ?string $outcome = null,
        public readonly ?bool $emailed = null,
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
            $payload->string('userID'),
            $payload->bool('created'),
            $payload->stringOrNull('outcome'),
            $payload->boolOrNull('emailed'),
        );
    }
}
