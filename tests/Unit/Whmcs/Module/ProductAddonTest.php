<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use WHMCS\Service\Addon;

/**
 * A WHMCS product add-on set to the Sign.net module: WHMCS runs the module with the id of the service it belongs to.
 */
final class ProductAddonTest extends ModuleTestCase
{
    private const REFUSAL = 'Sign.net extras are sold as configurable options, not as product add-ons. Set this '
        . 'add-on\'s module to none. Nothing was changed on the portal.';

    private ServiceLink $portal;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../modules/servers/signnet/signnet.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
        $this->portal = $this->link();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function commands(): iterable
    {
        require_once __DIR__ . '/../../../../modules/servers/signnet/signnet.php';
        $buttons = array_values(signnet_AdminCustomButtonArray());
        $commands = ['CreateAccount', 'SuspendAccount', 'UnsuspendAccount', 'TerminateAccount', 'ChangePackage'];
        foreach ([...$commands, ...$buttons] as $command) {
            yield $command => ['signnet_' . $command];
        }
    }

    #[Test]
    #[DataProvider('commands')]
    public function noCommandTouchesThePortalOfTheServiceItBelongsTo(string $command): void
    {
        self::assertIsCallable($command);
        self::assertSame(self::REFUSAL, $command($this->addonParams(['configoption3' => 'always'])));

        self::assertSame([], $this->calls());
        self::assertEquals($this->portal, $this->link());
    }

    #[Test]
    public function theModelAloneTellsItFromAService(): void
    {
        $params = $this->params(['configoption3' => 'always', 'model' => new Addon()]);

        self::assertSame(self::REFUSAL, signnet_TerminateAccount($params));
        self::assertSame([], $this->calls());
    }

    #[Test]
    public function itsPagesShowNoPortal(): void
    {
        self::assertSame(
            ['Sign.net portal' => htmlspecialchars(self::REFUSAL)],
            signnet_AdminServicesTabFields($this->addonParams()),
        );
        self::assertSame([], signnet_ClientArea($this->addonParams()));
        self::assertSame([], $this->calls());
    }

    #[Test]
    public function aCustomerIsNotToldWhyTheirCheckWasRefused(): void
    {
        self::assertSame(
            'We could not check your portal\'s address right now. Please try again later.',
            signnet_checkDomain($this->addonParams()),
        );
        self::assertSame(
            ['Sign.net: "Check again" on service #101 failed: ' . self::REFUSAL],
            WhmcsFake::activityMessages(),
        );
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function addonParams(array $overrides = []): array
    {
        return $this->params($overrides + ['addonId' => 55]);
    }

    private function link(): ServiceLink
    {
        return (new ServiceRepository())->find(self::SERVICE_ID) ?? self::fail('The service has a portal.');
    }
}
