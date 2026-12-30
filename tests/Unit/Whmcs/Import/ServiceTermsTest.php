<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Import;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\Whmcs\Import\ImportOrder;
use SignNet\Whmcs\Import\ProductOffer;
use SignNet\Whmcs\Import\ServiceTerms;
use SignNet\Whmcs\Import\WhmcsClient;

final class ServiceTermsTest extends TestCase
{
    /**
     * @return iterable<string, array{ServiceTerms, bool}> How the service reads, and whether that is what was chosen.
     */
    public static function terms(): iterable
    {
        yield 'as chosen' => [new ServiceTerms('Active', 'Semi-Annually', '49.00', '2030-01-31'), true];
        yield 'another status' => [new ServiceTerms('Pending', 'Semi-Annually', '49.00', '2030-01-31'), false];
        yield 'another cycle' => [new ServiceTerms('Active', 'Annually', '49.00', '2030-01-31'), false];
        yield 'another day' => [new ServiceTerms('Active', 'Semi-Annually', '49.00', '2030-01-01'), false];
    }

    #[Test]
    #[DataProvider('terms')]
    public function theyAreThoseOfTheOrderOnlyWhenAllOfThemAre(ServiceTerms $terms, bool $areThoseOfTheOrder): void
    {
        $order = new ImportOrder(
            1,
            '0f1e2d3c4b5a69788796a5b4c3d2e1f0',
            new WhmcsClient(7, 'Acme', 'Ada', 'Lovelace', 'ada@acme.test', 'Active'),
            new ProductOffer(3, 'Team portal', 'semiannually', '49.00 USD', false),
            '2030-01-31',
            'stripe',
        );

        self::assertSame($areThoseOfTheOrder, $terms->areThoseOf($order));
    }
}
