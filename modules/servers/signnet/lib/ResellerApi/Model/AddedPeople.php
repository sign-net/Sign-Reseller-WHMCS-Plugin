<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Model;

use SignNet\ResellerApi\Internal\Payload;

/**
 * What adding a list of people did.
 */
final class AddedPeople
{
    /**
     * @param list<AddedPerson> $people In the order they were listed.
     */
    public function __construct(public readonly array $people)
    {
    }

    /**
     * @param array<mixed> $data
     *
     * @throws \UnexpectedValueException When a required field is missing or mistyped.
     */
    public static function fromArray(array $data): self
    {
        return new self(Payload::of($data)->decodeList('results', [AddedPerson::class, 'fromArray']));
    }
}
