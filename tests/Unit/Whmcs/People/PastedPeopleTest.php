<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\People;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\ResellerApi\Model\NewPerson;
use SignNet\Whmcs\People\PastedPeople;

final class PastedPeopleTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function lines(): iterable
    {
        yield 'commas' => ['Ada, Lovelace, ada@example.com'];
        yield 'semicolons' => ['Ada;Lovelace;ada@example.com'];
        yield 'copied from a spreadsheet' => ["Ada\tLovelace\tada@example.com"];
        yield 'Arabic commas' => ['Ada، Lovelace، ada@example.com'];
        yield 'Arabic semicolons' => ['Ada؛ Lovelace؛ ada@example.com'];
        yield 'Japanese commas' => ['Ada、Lovelace、ada@example.com'];
        yield 'Chinese commas' => ['Ada，Lovelace，ada@example.com'];
        yield 'Chinese semicolons' => ['Ada；Lovelace；ada@example.com'];
        yield 'the address first' => ['ada@example.com, Ada, Lovelace'];
        yield 'space around it' => ["\t Ada ,Lovelace  ,  ada@example.com "];
        yield 'no-break spaces around it' => ["Ada\u{a0},\u{a0}Lovelace, ada@example.com\u{a0}"];
    }

    #[Test]
    #[DataProvider('lines')]
    public function itReadsAPersonFromALine(string $line): void
    {
        $pasted = PastedPeople::parse($line);

        self::assertEquals([new NewPerson('ada@example.com', 'Ada', 'Lovelace')], $pasted->people);
        self::assertSame([], $pasted->unreadable);
    }

    #[Test]
    public function itKeepsTheLinesItCannotRead(): void
    {
        $pasted = PastedPeople::parse(
            "First name, Last name, Email\n\nAda, Lovelace, ada@example.com\nBo Chan bo@example.com\n"
            . "Cy, , cy@example.com\nDee, Ng, Mrs, dee@example.com\nEd, Goh, ed@\nFay, Ho, \"Fay\" <fay@example.com>\n"
            . str_repeat('G', 51) . ", Ip, gus@example.com\nHal, Yeo, hal@example\nIda, Lim\xff, ida@example.com",
        );

        self::assertEquals([new NewPerson('ada@example.com', 'Ada', 'Lovelace')], $pasted->people);
        self::assertSame([
            'First name, Last name, Email',
            'Bo Chan bo@example.com',
            'Cy, , cy@example.com',
            'Dee, Ng, Mrs, dee@example.com',
            'Ed, Goh, ed@',
            'Fay, Ho, "Fay" <fay@example.com>',
            str_repeat('G', 51) . ', Ip, gus@example.com',
            'Hal, Yeo, hal@example',
            "Ida, Lim\xff, ida@example.com",
        ], $pasted->unreadable);
    }

    #[Test]
    public function itReadsAgainWhatItWrote(): void
    {
        $people = [
            new NewPerson('ada@acme.test', 'Ada', 'O\'Neil'),
            new NewPerson('bo@acme.test', 'B@o', str_repeat('é', 50)),
        ];

        self::assertEquals($people, PastedPeople::parse(PastedPeople::write($people))->people);
    }

    #[Test]
    public function itFindsNobodyInAnEmptyList(): void
    {
        $pasted = PastedPeople::parse("\n  \n\u{a0}\n");

        self::assertSame([], $pasted->people);
        self::assertSame([], $pasted->unreadable);
    }
}
