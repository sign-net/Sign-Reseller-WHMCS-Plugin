<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Customer;

use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use WHMCS\User\Client;
use WHMCS\User\User;

/**
 * How a customer gets from the service's Overview to its pages, through what WHMCS calls.
 */
final class ClientAreaPagesTest extends ModuleTestCase
{
    private const OFFERED = ['configoption5' => 'within_seats'];
    private const URL = 'clientarea.php?action=productdetails&id=101';

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../modules/servers/signnet/signnet.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        WhmcsFake::$client = new Client(self::CLIENT_ID, 70);
        WhmcsFake::$user = new User(70);
        $this->insertService(status: 'Active');
        $this->linkPortal();
        $this->queueToken();
    }

    protected function tearDown(): void
    {
        unset($_GET['customAction']);
        parent::tearDown();
    }

    #[Test]
    public function theOverviewLinksToWhatTheProductOffers(): void
    {
        $this->transport->queueData(self::portal());

        self::assertSame([], $this->overviewLinks([]));
        self::assertSame(
            ['people' => self::URL . '&customAction=people'],
            $this->overviewLinks(self::OFFERED),
        );
    }

    #[Test]
    public function peopleWaitUntilThePortalsAddressWorks(): void
    {
        $this->transport->queueData(self::portal(isConnected: false));

        self::assertSame([], $this->overviewLinks(self::OFFERED));
    }

    #[Test]
    public function aPageTakesTheOverviewsPlace(): void
    {
        $this->transport->queueData(self::portal());
        $this->transport->queueData(['members' => [ApiFixtures::user()]]);
        $_GET['customAction'] = 'people';

        $area = signnet_ClientArea($this->params(self::OFFERED));

        self::assertSame('templates/people.tpl', $area['tabOverviewReplacementTemplate'] ?? null);
        self::assertArrayNotHasKey('tabOverviewModuleOutputTemplate', $area);
        self::assertCount(1, $area['templateVariables']['signnet']['people']);
    }

    #[Test]
    public function aPageTheProductDoesNotOfferIsTheOverview(): void
    {
        $this->transport->queueData(self::portal());
        $_GET['customAction'] = 'people';

        $area = signnet_ClientArea($this->params());

        self::assertSame('templates/overview.tpl', $area['tabOverviewModuleOutputTemplate'] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    private static function portal(bool $isConnected = true): array
    {
        return R::label([
            'status' => 'Active',
            'domainSetup' => ['verified' => $isConnected] + ApiFixtures::domainSetup(),
        ]);
    }

    /**
     * @param array<string, string> $settings The product's Module Settings.
     *
     * @return array<string, string>
     */
    private function overviewLinks(array $settings): array
    {
        return signnet_ClientArea($this->params($settings))['templateVariables']['signnet']['pages'];
    }
}
