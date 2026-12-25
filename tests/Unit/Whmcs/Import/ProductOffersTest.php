<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Import;

use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Tests\Support\WhmcsCatalogueSchema;
use SignNet\Whmcs\Import\ProductOffer;
use SignNet\Whmcs\Import\ProductOffers;
use SignNet\Whmcs\Import\WhmcsClient;

final class ProductOffersTest extends DatabaseTestCase
{
    private int $dollars;
    private int $euros;

    protected function setUp(): void
    {
        parent::setUp();
        WhmcsCatalogueSchema::create();
        $this->dollars = WhmcsCatalogueSchema::insertCurrency('USD', true);
        $this->euros = WhmcsCatalogueSchema::insertCurrency('EUR');
    }

    #[Test]
    public function itOffersEachCycleAProductIsSoldForInTheClientsCurrency(): void
    {
        $productId = $this->insertProduct('Team &amp; Co', 'pkg-1', ['monthly' => '49.00', 'annually' => '490.00']);
        WhmcsCatalogueSchema::insertPrice('product', $productId, $this->euros, ['quarterly' => '120.00']);

        self::assertSame(
            [
                "$productId:monthly" => "Team & Co (#$productId): Monthly, 49.00 USD",
                "$productId:annually" => "Team & Co (#$productId): Annually, 490.00 USD",
            ],
            $this->labels(null),
        );
        self::assertSame(
            ["$productId:quarterly" => "Team & Co (#$productId): Quarterly, 120.00 EUR"],
            $this->labels(null, $this->euros, 'EUR'),
        );
    }

    #[Test]
    public function aPriceOfSomethingElseWithTheProductsIdIsNotItsPrice(): void
    {
        $productId = $this->insertProduct('Team', 'pkg-1', []);
        WhmcsCatalogueSchema::insertPrice('configoptions', $productId, $this->dollars, ['monthly' => '5.00']);

        self::assertSame([], $this->labels(null));
    }

    #[Test]
    public function thoseThatSellThePortalsPackageComeFirstAndEachInOrderOfName(): void
    {
        $proId = $this->insertProduct('Pro', 'pkg-2', ['monthly' => '99.00']);
        $basicId = $this->insertProduct('Basic', 'pkg-3', ['monthly' => '9.00']);
        $teamId = $this->insertProduct('Team', ' pkg-1 ', ['monthly' => '49.00']);

        self::assertSame(
            [
                "$teamId:monthly" => "Team (#$teamId): Monthly, 49.00 USD",
                "$basicId:monthly" => "Basic (#$basicId): Monthly, 9.00 USD (sells another package)",
                "$proId:monthly" => "Pro (#$proId): Monthly, 99.00 USD (sells another package)",
            ],
            $this->labels('pkg-1'),
        );
    }

    #[Test]
    public function eachCycleIsNamedAsWhmcsNamesItOnAService(): void
    {
        $productId = $this->insertProduct('Team', 'pkg-1', array_fill_keys(
            ['monthly', 'quarterly', 'semiannually', 'annually', 'biennially', 'triennially'],
            '1.00',
        ));

        self::assertSame(
            ['Monthly', 'Quarterly', 'Semi-Annually', 'Annually', 'Biennially', 'Triennially'],
            array_values(array_map(
                static fn (string $label): string => str_replace(["Team (#$productId): ", ', 1.00 USD'], '', $label),
                $this->labels(null),
            )),
        );
    }

    #[Test]
    public function aFreeProductIsOfferedOnce(): void
    {
        $productId = $this->insertProduct('Trial', 'pkg-1', ['monthly' => '0.00'], ['paytype' => 'free']);

        self::assertSame(["$productId:free" => "Trial (#$productId): Free"], $this->labels(null));
    }

    #[Test]
    public function aRetiredProductIsOffered(): void
    {
        $productId = $this->insertProduct('Old plan', 'pkg-1', ['monthly' => '9.00'], ['retired' => 1]);

        self::assertSame(["$productId:monthly"], array_keys($this->labels(null)));
    }

    #[Test]
    public function aProductPaidOnceOrWithoutAPackageOrOfAnotherModuleIsNot(): void
    {
        $this->insertProduct('Lifetime', 'pkg-1', ['monthly' => '900.00'], ['paytype' => 'onetime']);
        $this->insertProduct('No package', '', ['monthly' => '49.00']);
        $this->insertProduct('Hosting', 'pkg-1', ['monthly' => '49.00'], ['servertype' => 'cpanel']);

        self::assertSame([], $this->labels(null));
    }

    /**
     * @param array<string, string> $prices In US dollars, by billing cycle.
     * @param array<string, string|int> $columns
     */
    private function insertProduct(string $name, string $packageId, array $prices, array $columns = []): int
    {
        $productId = WhmcsCatalogueSchema::insertProduct(
            $name,
            'signnet',
            $columns + ['configoption1' => $packageId, 'configoption2' => '', 'configoption3' => ''],
        );
        WhmcsCatalogueSchema::insertPrice('product', $productId, $this->dollars, $prices);

        return $productId;
    }

    /**
     * @return array<string, string>
     */
    private function labels(?string $packageId, ?int $currencyId = null, string $currencyCode = 'USD'): array
    {
        $client = new WhmcsClient(
            7,
            'Acme',
            'Ada',
            'Lovelace',
            'ada@acme.test',
            'Active',
            $currencyId ?? $this->dollars,
            $currencyCode,
        );

        return array_map(
            static fn (ProductOffer $offer): string => $offer->label(),
            ProductOffers::forClient($client, $packageId),
        );
    }
}
