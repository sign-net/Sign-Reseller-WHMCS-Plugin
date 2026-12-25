<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Import;

use SignNet\Whmcs\Admin\CatalogueLabels;

/**
 * One way to bill a client for a portal: a product, on one of its billing cycles.
 */
final class ProductOffer
{
    /** The billing cycle of a product that is never billed. */
    public const FREE = 'free';

    /** What WHMCS calls each billing cycle on a service. */
    private const CYCLES = [
        'monthly' => 'Monthly',
        'quarterly' => 'Quarterly',
        'semiannually' => 'Semi-Annually',
        'annually' => 'Annually',
        'biennially' => 'Biennially',
        'triennially' => 'Triennially',
        self::FREE => 'Free Account',
    ];

    /**
     * @param string $productName Plain text.
     * @param string $cycle As WHMCS's AddOrder takes it.
     * @param string $price With its currency, such as "49.00 SGD"; empty for a free product.
     * @param bool $sellsAnotherPackage Whether the portal holds a package that is not this product's.
     */
    public function __construct(
        public readonly int $productId,
        public readonly string $productName,
        public readonly string $cycle,
        public readonly string $price,
        public readonly bool $sellsAnotherPackage,
    ) {
    }

    /** What a form calls it. */
    public function key(): string
    {
        return $this->productId . ':' . $this->cycle;
    }

    public function label(): string
    {
        return CatalogueLabels::product($this->productId, $this->productName) . ': '
            . ($this->isFree() ? 'Free' : $this->cycleName() . ', ' . $this->price)
            . ($this->sellsAnotherPackage ? ' (sells another package)' : '');
    }

    public function isFree(): bool
    {
        return $this->cycle === self::FREE;
    }

    public function cycleName(): string
    {
        return self::CYCLES[$this->cycle];
    }
}
