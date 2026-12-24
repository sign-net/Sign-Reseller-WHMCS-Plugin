<?php

/**
 * Sign.net Reseller addon: packages, add-ons and the reseller dashboard.
 *
 * WHMCS calls these functions by name; each hands over to a class in SignNet\Whmcs\Admin. The classes are in
 * the server module's folder: without it the addon only says so, and can still be deactivated.
 */

declare(strict_types=1);

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

const SIGNNET_RESELLER_INCOMPLETE = 'Sign.net Reseller cannot run: the folder modules/servers/signnet is missing or '
    . 'incomplete. Upload it again from the plugin\'s zip file. To remove the plugin instead, deactivate this addon '
    . '(System Settings > Addon Modules), then delete the folder modules/addons/signnet_reseller.';

$signnetAutoload = __DIR__ . '/../../servers/signnet/lib/autoload.php';
if (is_file($signnetAutoload)) {
    require_once $signnetAutoload;
}

/**
 * @return array<string, mixed>
 */
function signnet_reseller_config(): array
{
    if (class_exists(\SignNet\Whmcs\Admin\AddonConfig::class)) {
        return \SignNet\Whmcs\Admin\AddonConfig::build();
    }

    return [
        'name' => 'Sign.net Reseller',
        'description' => SIGNNET_RESELLER_INCOMPLETE,
        // No release has this version, so WHMCS sees a change and runs the upgrade once the folder is back.
        'version' => '0.0.0',
        'author' => 'Sign.net',
        'fields' => [],
    ];
}

/**
 * @return array{status: string, description: string}
 */
function signnet_reseller_activate(): array
{
    return class_exists(\SignNet\Whmcs\Admin\AddonLifecycle::class)
        ? \SignNet\Whmcs\Admin\AddonLifecycle::activate()
        : ['status' => 'error', 'description' => SIGNNET_RESELLER_INCOMPLETE];
}

/**
 * @return array{status: string, description: string}
 */
function signnet_reseller_deactivate(): array
{
    return [
        'status' => 'success',
        'description' => 'Sign.net Reseller is deactivated. Its portal links and data are kept. If you activate it '
            . 'again, check its settings: WHMCS may not have kept them.',
    ];
}

/**
 * WHMCS passes the previously installed version; every step is idempotent, so it is not needed.
 */
function signnet_reseller_upgrade(): void
{
    if (class_exists(\SignNet\Whmcs\Admin\AddonLifecycle::class)) {
        \SignNet\Whmcs\Admin\AddonLifecycle::upgrade();
    }
}

/**
 * @param array<string, mixed> $vars
 */
function signnet_reseller_output(array $vars): void
{
    if (!class_exists(\SignNet\Whmcs\Admin\AdminRouter::class)) {
        echo '<div class="alert alert-danger">' . htmlspecialchars(SIGNNET_RESELLER_INCOMPLETE) . '</div>';

        return;
    }
    echo (new \SignNet\Whmcs\Admin\AdminRouter())->render(
        $vars,
        $_GET,
        $_POST,
        is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET',
        $_FILES,
    );
}
