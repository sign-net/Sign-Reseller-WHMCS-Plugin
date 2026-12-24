<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\Tests\Support\PhpProcess;

/**
 * The addon's files when the server module's folder, which holds the plugin's classes, is missing or incomplete:
 * WHMCS still loads both on its pages.
 */
final class MissingServerModuleTest extends TestCase
{
    private const MESSAGE = 'Sign.net Reseller cannot run: the folder modules/servers/signnet is missing or '
        . 'incomplete. Upload it again from the plugin\'s zip file. To remove the plugin instead, deactivate this '
        . 'addon (System Settings > Addon Modules), then delete the folder modules/addons/signnet_reseller.';

    private const HOOKS_SCRIPT = <<<'PHP'
        define('WHMCS', true);
        $hooks = [];
        function add_hook(string $hook): void
        {
            $GLOBALS['hooks'][] = $hook;
        }
        require $argv[1] . '/modules/addons/signnet_reseller/hooks.php';
        echo json_encode($hooks);
        PHP;

    private const ADDON_SCRIPT = <<<'PHP'
        define('WHMCS', true);
        require $argv[1] . '/modules/addons/signnet_reseller/signnet_reseller.php';
        signnet_reseller_upgrade();
        ob_start();
        signnet_reseller_output([]);
        $page = ob_get_clean();
        echo json_encode([
            'config' => signnet_reseller_config(),
            'activated' => signnet_reseller_activate(),
            'page' => $page,
            'deactivated' => signnet_reseller_deactivate(),
        ]);
        PHP;

    private string $whmcs;

    protected function setUp(): void
    {
        $this->whmcs = sys_get_temp_dir() . '/signnet-' . bin2hex(random_bytes(8));
        $this->copyFromThePlugin('modules/addons/signnet_reseller', 'hooks.php');
        $this->copyFromThePlugin('modules/addons/signnet_reseller', 'signnet_reseller.php');
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->whmcs, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->whmcs);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function foldersWithoutTheClasses(): iterable
    {
        yield 'missing' => [false];
        yield 'incomplete' => [true];
    }

    #[Test]
    #[DataProvider('foldersWithoutTheClasses')]
    public function theHooksFileHooksNothing(bool $hasTheAutoloader): void
    {
        $this->makeServerModuleFolder($hasTheAutoloader);

        self::assertSame([], PhpProcess::run(self::HOOKS_SCRIPT, $this->whmcs));
    }

    #[Test]
    #[DataProvider('foldersWithoutTheClasses')]
    public function theAddonSaysWhatIsWrongAndCanBeDeactivated(bool $hasTheAutoloader): void
    {
        $this->makeServerModuleFolder($hasTheAutoloader);

        self::assertSame(
            [
                'config' => [
                    'name' => 'Sign.net Reseller',
                    'description' => self::MESSAGE,
                    'version' => '0.0.0',
                    'author' => 'Sign.net',
                    'fields' => [],
                ],
                'activated' => ['status' => 'error', 'description' => self::MESSAGE],
                'page' => '<div class="alert alert-danger">' . htmlspecialchars(self::MESSAGE) . '</div>',
                'deactivated' => [
                    'status' => 'success',
                    'description' => 'Sign.net Reseller is deactivated. Its portal links and data are kept. If '
                        . 'you activate it again, check its settings: WHMCS may not have kept them.',
                ],
            ],
            PhpProcess::run(self::ADDON_SCRIPT, $this->whmcs),
        );
    }

    private function makeServerModuleFolder(bool $hasTheAutoloader): void
    {
        if ($hasTheAutoloader) {
            $this->copyFromThePlugin('modules/servers/signnet/lib', 'autoload.php');
        }
    }

    private function copyFromThePlugin(string $folder, string $file): void
    {
        $copyFolder = $this->whmcs . '/' . $folder;
        if (!is_dir($copyFolder)) {
            mkdir($copyFolder, 0700, true);
        }
        copy(dirname(__DIR__, 4) . '/' . $folder . '/' . $file, $copyFolder . '/' . $file);
    }
}
