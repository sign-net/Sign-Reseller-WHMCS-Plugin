<?php

/**
 * Sign.net Reseller addon hooks: checkout validation of portal addresses, the welcome email's merge
 * fields, a warning when a service is deleted whose portal is live, or may exist, and what WHMCS's cron
 * does for portals: it checks new addresses and reads what portals used.
 *
 * WHMCS loads this file on every page while the addon is active; each hook hands over to a class in
 * SignNet\Whmcs\Hooks, and HookGuard keeps a plugin failure from breaking the page.
 */

declare(strict_types=1);

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

$signnetAutoload = __DIR__ . '/../../servers/signnet/lib/autoload.php';
if (is_file($signnetAutoload)) {
    require_once $signnetAutoload;
}

// The classes are in the server module's folder. When it is missing or incomplete, WHMCS's pages must still
// open, so nothing is hooked; the addon's page says what is wrong.
if (!class_exists(\SignNet\Whmcs\Hooks\HookGuard::class)) {
    return;
}

add_hook(
    'ShoppingCartValidateCheckout',
    1,
    /** @param array<string, mixed> $vars */
    static function (array $vars): array {
        return \SignNet\Whmcs\Hooks\HookGuard::run(
            'ShoppingCartValidateCheckout',
            // Whether WHMCS runs this hook for an order an import places is not documented.
            static fn (): array => \SignNet\Whmcs\Import\PortalImport::isRunning()
                ? []
                : (new \SignNet\Whmcs\Hooks\CartValidator())->validate($_SESSION['cart']['products'] ?? [], $vars),
            [],
        );
    },
);

add_hook(
    'EmailPreSend',
    1,
    /** @param array<string, mixed> $vars */
    static function (array $vars): array {
        return \SignNet\Whmcs\Hooks\HookGuard::run(
            'EmailPreSend',
            static fn (): array => (new \SignNet\Whmcs\Hooks\WelcomeEmailFields())->mergeFields($vars),
            [],
        );
    },
);

add_hook(
    'ClientAreaPageProductDetails',
    1,
    /** @param array<string, mixed> $vars */
    static function (array $vars): array {
        return \SignNet\Whmcs\Hooks\HookGuard::run(
            'ClientAreaPageProductDetails',
            static fn (): array => (new \SignNet\Whmcs\Hooks\ProductPage())->variables($vars),
            [],
        );
    },
);

add_hook('AfterCronJob', 1, static function (): void {
    $tasks = [
        static fn () => (new \SignNet\Whmcs\Hooks\HourlyUsage())->read(),
        static fn () => (new \SignNet\Whmcs\Hooks\AddressCheck())->run(),
        static fn () => \SignNet\Whmcs\Db\Cache::prune(),
    ];
    foreach ($tasks as $task) {
        \SignNet\Whmcs\Hooks\HookGuard::run('AfterCronJob', $task, null);
    }
});

add_hook(
    'ServiceDelete',
    1,
    /** @param array<string, mixed> $vars */
    static function (array $vars): void {
        \SignNet\Whmcs\Hooks\HookGuard::run(
            'ServiceDelete',
            static fn () => (new \SignNet\Whmcs\Hooks\OrphanedPortalFlagger())->flag($vars),
            null,
        );
    },
);
