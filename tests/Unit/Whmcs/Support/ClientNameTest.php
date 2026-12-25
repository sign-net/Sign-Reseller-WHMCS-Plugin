<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Support;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\Whmcs\Support\ClientName;

final class ClientNameTest extends TestCase
{
    #[Test]
    public function aClientGoesByTheirCompanyOrElseTheirOwnName(): void
    {
        $person = ['firstname' => 'Pat', 'lastname' => 'O&#039;Hara'];

        self::assertSame('O\'Hara & Sons', ClientName::of(['companyname' => 'O&#039;Hara &amp; Sons'] + $person));
        self::assertSame('Pat O\'Hara', ClientName::of(['companyname' => ' '] + $person));
        self::assertSame('Pat', ClientName::of(['firstname' => 'Pat']));
    }
}
