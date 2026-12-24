<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Provisioning;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Tests\Support\VersionOneTables;
use SignNet\Whmcs\Provisioning\SignNetDomain;

final class SignNetDomainTest extends DatabaseTestCase
{
    #[Test]
    #[DataProvider('addresses')]
    public function itCoversSignNetsDomainAndEveryNameUnderIt(string $hostname, bool $isCovered): void
    {
        self::learnSignNetsOwnDomain();

        self::assertSame($isCovered, SignNetDomain::covers($hostname));
    }

    /**
     * @return iterable<array{string, bool}>
     */
    public static function addresses(): iterable
    {
        yield 'the domain itself' => ['sign.test', true];
        yield 'a name under it' => ['acme.sign.test', true];
        yield 'one deeper' => ['portal.acme.sign.test', true];
        yield 'a customer\'s own' => ['sign.acme.test', false];
        yield 'one that ends alike' => ['mysign.test', false];
        yield 'one that begins alike' => ['sign.test.acme.test', false];
    }

    #[Test]
    public function itCoversNothingUntilSignNetHasNamedItsDomain(): void
    {
        self::assertFalse(SignNetDomain::covers('acme.sign.test'));

        VersionOneTables::createTokenTable();
        self::assertFalse(SignNetDomain::covers('acme.sign.test'), 'Nor does a table the upgrade has yet to reach.');
    }
}
