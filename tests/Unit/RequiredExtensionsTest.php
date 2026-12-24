<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The PHP extensions README lists are all the plugin needs.
 */
final class RequiredExtensionsTest extends TestCase
{
    /** Part of PHP, unless it was built without ctype or filter. */
    private const BUILT_IN = ['Core', 'ctype', 'date', 'filter', 'hash', 'pcre', 'random', 'SPL', 'standard'];

    /** README requires curl and json, and calls intl optional. */
    private const LISTED = ['curl', 'json', 'intl'];

    #[Test]
    public function thePluginCallsNoFunctionOfAnotherExtension(): void
    {
        $others = [];
        foreach ($this->pluginFiles() as $file) {
            foreach ($this->builtInFunctionsNamedIn($file) as $function => $extension) {
                if (!in_array($extension, [...self::BUILT_IN, ...self::LISTED], true)) {
                    $others[] = $function . '() of ' . $extension . ' in ' . basename($file);
                }
            }
        }

        self::assertSame([], $others);
    }

    /**
     * @return list<string>
     */
    private function pluginFiles(): array
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/modules'));
        $phpFiles = [];
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $phpFiles[] = $file->getPathname();
            }
        }
        self::assertNotSame([], $phpFiles);

        return $phpFiles;
    }

    /**
     * @return array<string, string|false> Function => the extension it is of.
     */
    private function builtInFunctionsNamedIn(string $file): array
    {
        $functions = [];
        foreach (\PhpToken::tokenize((string) file_get_contents($file)) as $token) {
            if ($token->is([T_STRING, T_NAME_FULLY_QUALIFIED]) && function_exists($token->text)) {
                $function = new \ReflectionFunction($token->text);
                if ($function->isInternal()) {
                    $functions[$function->getName()] = $function->getExtensionName();
                }
            }
        }

        return $functions;
    }
}
