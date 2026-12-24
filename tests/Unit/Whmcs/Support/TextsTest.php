<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\Tests\Support\PhpProcess;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Whmcs\Support\Texts;

final class TextsTest extends TestCase
{
    private const KEY = 'signnet_package_title';
    private const VALUES = ['package' => 'Starter'];
    private const DAMAGED_SCRIPT = <<<'PHP'
        $logged = [];
        function logActivity(string $message): void
        {
            $GLOBALS['logged'][] = $message;
        }
        require $argv[1] . '/lib/Whmcs/Support/Texts.php';
        $texts = SignNet\Whmcs\Support\Texts::forCustomer();
        echo json_encode(['texts' => $texts->all(), 'text' => $texts->get('signnet_overview_open'), 'log' => $logged]);
        PHP;

    protected function setUp(): void
    {
        WhmcsFake::reset();
    }

    #[Test]
    public function customersReadTheResellersText(): void
    {
        WhmcsFake::$texts[self::KEY] = 'Votre formule : :package';

        self::assertSame('Votre formule : Starter', Texts::forCustomer()->get(self::KEY, self::VALUES));
        self::assertSame('Votre formule : :package', Texts::forCustomer()->all()['package_title']);
    }

    /**
     * @return iterable<string, array{mixed}> What WHMCS may answer for a key it has no text for, or cannot read.
     */
    public static function answersThatAreNoText(): iterable
    {
        yield 'the key' => [self::KEY];
        yield 'nothing' => [null];
        yield 'an empty text' => [''];
        yield 'a blank text' => [" \n"];
        yield 'a group of texts' => [['title' => 'Votre formule']];
        yield 'bytes that are not UTF-8' => ["Votre pr\xE9f\xE9r\xE9e"];
        yield 'an error' => [new \Error('No language is loaded.')];
    }

    #[Test]
    #[DataProvider('answersThatAreNoText')]
    public function theyReadThePluginsEnglishWhereThereIsNone(mixed $answer): void
    {
        WhmcsFake::$texts[self::KEY] = $answer;

        self::assertSame('Your package: Starter', Texts::forCustomer()->get(self::KEY, self::VALUES));
        self::assertSame('Your package: :package', Texts::forCustomer()->all()['package_title']);
    }

    #[Test]
    public function administratorsReadThePluginsEnglish(): void
    {
        WhmcsFake::$texts[self::KEY] = 'Votre formule : :package';

        self::assertSame('Your package: Starter', (new Texts())->get(self::KEY, self::VALUES));
    }

    #[Test]
    public function aTextIsReadAsHtmlAndGivenAsPlainText(): void
    {
        WhmcsFake::$texts[self::KEY] =
            '&laquo; :package &raquo; &amp; d&eacute;j&agrave; <b>R&D</b> &#039;&quot;&apos;';

        self::assertSame(
            '« Starter » & déjà <b>R&D</b> \'"\'',
            Texts::forCustomer()->get(self::KEY, self::VALUES),
            'The page escapes it, so a tag shows and does nothing.',
        );
    }

    #[Test]
    public function aTextMayRepeatAValueOrLeaveItOut(): void
    {
        WhmcsFake::$texts[self::KEY] = ':package, encore :package';
        self::assertSame('Starter, encore Starter', Texts::forCustomer()->get(self::KEY, self::VALUES));

        WhmcsFake::$texts[self::KEY] = 'Votre formule';
        self::assertSame('Votre formule', Texts::forCustomer()->get(self::KEY, self::VALUES));
    }

    /**
     * @return iterable<string, array{string, string}> What is left of texts.php, and what the log says of it.
     */
    public static function damagedFiles(): iterable
    {
        yield 'a stray quote' => [
            '<?php $_LANG["signnet_overview_open"] = "Open "the" portal";',
            'syntax error, unexpected identifier "the"',
        ];
        yield 'nothing' => ['', 'it is missing or empty'];
    }

    #[Test]
    #[DataProvider('damagedFiles')]
    public function pagesGoOnWithoutWordsWhenTheFileIsDamaged(string $file, string $fault): void
    {
        $module = sys_get_temp_dir() . '/signnet-' . bin2hex(random_bytes(8));
        $folder = $module . '/lib/Whmcs/Support';
        mkdir($folder, 0700, true);
        copy(dirname(__DIR__, 4) . '/modules/servers/signnet/lib/Whmcs/Support/Texts.php', $folder . '/Texts.php');
        file_put_contents($module . '/texts.php', $file);

        $answer = PhpProcess::run(self::DAMAGED_SCRIPT, $module);

        array_map('unlink', [$folder . '/Texts.php', $module . '/texts.php']);
        array_map('rmdir', [$folder, dirname($folder), dirname($folder, 2), $module]);
        self::assertSame([], $answer['texts']);
        self::assertSame('signnet_overview_open', $answer['text']);
        self::assertSame(
            ['Sign.net: customers\' pages have no words, because modules/servers/signnet/texts.php is damaged: '
                . $fault . '. Upload the plugin\'s own copy of it again.'],
            $answer['log'],
            'Once, however many texts a page asks for.',
        );
    }

    #[Test]
    public function aValueIsShownAsItIs(): void
    {
        self::assertSame(
            ':used &amp;: 1 of 2 used',
            Texts::forCustomer()->get('signnet_usage_used', ['item' => ':used &amp;', 'used' => 1, 'covered' => 2]),
        );
    }
}
