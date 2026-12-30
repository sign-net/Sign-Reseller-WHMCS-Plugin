<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Import;

use SignNet\Whmcs\Support\Submitted;

/**
 * How a client is to be billed for a portal, as the administrator entered it.
 */
final class ImportForm
{
    /**
     * @param string $offer The key of a ProductOffer.
     */
    public function __construct(
        public readonly string $offer = '',
        public readonly string $nextDueDate = '',
        public readonly string $paymentMethod = '',
        public readonly bool $makesOwner = false,
    ) {
    }

    /**
     * @param array<mixed> $post
     */
    public static function fromPost(array $post): self
    {
        return new self(
            Submitted::text($post, 'offer'),
            Submitted::text($post, 'next_due_date'),
            Submitted::text($post, 'payment_method'),
            Submitted::text($post, 'make_owner') !== '',
        );
    }

    /**
     * @param array<string, ProductOffer> $offers
     * @param array<string, string> $paymentMethods By system name.
     *
     * @return list<string> What has to be corrected.
     */
    public function problems(array $offers, array $paymentMethods): array
    {
        $offer = $offers[$this->offer] ?? null;

        return array_keys(array_filter([
            'Choose a product and billing cycle.' => $offer === null,
            'Give a next due date after today.' => $offer?->isFree() !== true && !$this->isDueLater(),
            'A free product is never due. Clear the next due date, or choose another product.'
                => $offer?->isFree() === true && $this->nextDueDate !== '',
            'Choose a payment method.' => !isset($paymentMethods[$this->paymentMethod]),
        ]));
    }

    /**
     * The import it asks for, once it has no problems.
     *
     * @param array<string, ProductOffer> $offers
     */
    public function order(int $serverId, string $tenantId, WhmcsClient $client, array $offers): ImportOrder
    {
        $offer = $offers[$this->offer];

        return new ImportOrder(
            $serverId,
            $tenantId,
            $client,
            $offer,
            $offer->isFree() ? null : $this->nextDueDate,
            $this->paymentMethod,
            $this->makesOwner,
        );
    }

    private function isDueLater(): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $this->nextDueDate);

        return $date !== false
            && $date->format('Y-m-d') === $this->nextDueDate
            && $this->nextDueDate > date('Y-m-d');
    }
}
