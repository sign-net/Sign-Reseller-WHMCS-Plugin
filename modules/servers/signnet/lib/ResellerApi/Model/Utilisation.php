<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Model;

use SignNet\ResellerApi\Internal\Payload;

/**
 * What each live private label used in the reseller's current cycle, against what it holds.
 *
 * The cycle is the reseller's own Sign.net plan's, not a calendar month's; without a plan there is none, and no
 * private label is listed.
 */
final class Utilisation
{
    /**
     * @param int|null $cycleStart Milliseconds since the Unix epoch; null without a plan.
     * @param int|null $cycleEnd When the next cycle starts; null without a plan, and for a plan bought once.
     * @param int $total How many private labels there are, over every page.
     * @param list<UtilisationPrivateLabel> $privateLabels
     */
    public function __construct(
        public readonly ?int $cycleStart,
        public readonly ?int $cycleEnd,
        public readonly int $total,
        public readonly array $privateLabels,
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
        $cycle = $payload->objectOrNull('cycle');

        return new self(
            $cycle?->int('start'),
            $cycle?->intOrNull('end'),
            $payload->int('total'),
            $payload->decodeList('privateLabels', [UtilisationPrivateLabel::class, 'fromArray']),
        );
    }

    /**
     * With the private labels of the page after this one.
     */
    public function withPage(self $next): self
    {
        return new self(
            $this->cycleStart,
            $this->cycleEnd,
            $this->total,
            [...$this->privateLabels, ...$next->privateLabels],
        );
    }
}
