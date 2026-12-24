<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * texts.php, which a reseller copies lines from, and that customers read nothing of the plugin's that is not in it.
 */
final class CustomerTextsTest extends TestCase
{
    private const MODULE = __DIR__ . '/../../modules/servers/signnet/';

    /** What else the code names like a text: the welcome email's fields, and the addon. */
    private const OTHER_NAMES = [
        'signnet_dns_records',
        'signnet_domain_ready',
        'signnet_owner_email',
        'signnet_portal_host',
        'signnet_portal_name',
        'signnet_portal_url',
        'signnet_reseller',
    ];

    #[Test]
    public function aResellerCanCopyEveryLineAsItStands(): void
    {
        $lines = explode("\n", (string) file_get_contents(self::MODULE . 'texts.php'));
        $texts = (array) preg_grep('/\$_LANG/', $lines);
        $asCopied = '/^\$_LANG\[\'signnet_[a-z_]+\'\] = "[^"$\\\\<>]+";$/';

        $others = preg_grep($asCopied, $texts, PREG_GREP_INVERT);
        self::assertSame([], $others, 'One line, and nothing PHP or HTML reads.');
        self::assertCount(count($texts), self::texts(), 'No text is there twice.');
    }

    #[Test]
    public function theyReadRightInWhateverCharsetWhmcsIsSetTo(): void
    {
        self::assertSame([], preg_grep('/[^ -~]/', self::texts()));
    }

    #[Test]
    public function noTextNamesSignNet(): void
    {
        self::assertSame([], preg_grep('/sign\.net/i', self::texts()));
    }

    #[Test]
    public function everyTextIsShownSomewhereAndNoOtherIsAskedFor(): void
    {
        $named = [...self::namedInTemplates(), ...self::namedInCode()];
        $keys = array_keys(self::texts());

        self::assertSame([], array_values(array_diff($keys, $named)), 'Shown nowhere.');
        self::assertSame([], array_values(array_diff($named, $keys, self::OTHER_NAMES)), 'Not in texts.php.');
    }

    #[Test]
    public function aTemplateShowsOnlyTextsThatNeedNoValue(): void
    {
        $shown = array_intersect_key(self::texts(), array_flip(self::namedInTemplates()));

        self::assertNotSame([], $shown);
        self::assertSame([], preg_grep('/:[a-z]/', $shown));
    }

    #[Test]
    public function theTemplatesHoldNoWordsOfTheirOwn(): void
    {
        foreach (self::templates() as $name => $template) {
            preg_match_all('/<script.*?<\/script>/s', $template, $scripts);
            preg_match_all('/(["\'`])\p{Lu}\p{Ll}.*?\1/u', implode('', $scripts[0]), $said);
            self::assertSame([], $said[0], $name . ': in its script.');

            $page = (string) preg_replace(['/<script.*?<\/script>/s', '/\{[^{}]*\}/'], '', $template);
            $read = '/ (?:aria-label|title|alt|placeholder|data-confirm|data-copied)="([^"]*)"/';
            preg_match_all($read, $page, $attributes);
            $words = html_entity_decode(strip_tags(implode(' ', [$page, ...$attributes[1]])));
            preg_match_all('/\p{L}+/u', $words, $own);
            self::assertSame([], $own[0], $name);
        }
    }

    #[Test]
    public function theTemplatesEscapeWhateverTheyShow(): void
    {
        foreach (self::templates() as $name => $template) {
            preg_match_all('/\{\$[^{}]*\}/', $template, $shown);

            self::assertNotSame([], $shown[0]);
            self::assertSame([], preg_grep('/\|escape\}$/', $shown[0], PREG_GREP_INVERT), $name);
        }
    }

    /**
     * @return array<string, string> Key => English.
     */
    private static function texts(): array
    {
        $_LANG = [];
        include self::MODULE . 'texts.php';

        return $_LANG;
    }

    /**
     * @return array<string, string> Path => template, without its comments.
     */
    private static function templates(): array
    {
        return array_map(
            static fn (string $template): string => (string) preg_replace('/\{\*.*?\*\}/s', '', $template),
            self::files('templates', 'tpl'),
        );
    }

    /**
     * @return list<string> Keys.
     */
    private static function namedInTemplates(): array
    {
        preg_match_all('/\$signnet\.text\.([a-z_]+)/', implode('', self::templates()), $names);

        return array_map(static fn (string $name): string => 'signnet_' . $name, $names[1]);
    }

    /**
     * @return list<string> Every string in the code that reads like a key.
     */
    private static function namedInCode(): array
    {
        preg_match_all('/\'(signnet_[a-z_]+)\'/', implode('', self::files('lib/Whmcs', 'php')), $names);

        return $names[1];
    }

    /**
     * @return array<string, string> Path => what it holds, for each such file under the folder.
     */
    private static function files(string $folder, string $extension): array
    {
        $contents = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::MODULE . $folder));
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === $extension) {
                $contents[$file->getPathname()] = (string) file_get_contents($file->getPathname());
            }
        }

        return $contents;
    }
}
