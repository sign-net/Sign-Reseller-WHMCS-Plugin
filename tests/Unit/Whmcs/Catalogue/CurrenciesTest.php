<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Catalogue;

use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Tests\Support\WhmcsCatalogueSchema;
use SignNet\Whmcs\Catalogue\Currencies;

final class CurrenciesTest extends DatabaseTestCase
{
    #[Test]
    public function itListsTheDefaultCurrencyFirst(): void
    {
        WhmcsCatalogueSchema::create();
        $euroId = WhmcsCatalogueSchema::insertCurrency('EUR');
        WhmcsCatalogueSchema::insertCurrency('GBP');
        WhmcsCatalogueSchema::insertCurrency('USD', true);

        self::assertSame(['USD', 'EUR', 'GBP'], Currencies::codes());
        self::assertSame(['USD', 'GBP'], Currencies::codesExcept([$euroId]));
    }
}
