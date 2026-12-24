<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Whmcs\Db\Schema;
use WHMCS\Database\Capsule;

/**
 * How an administrator learns why the client area or the service page could not show a portal.
 */
final class PageFailureLogTest extends ModuleTestCase
{
    private const CLIENT_AREA_LOGGED = 'Sign.net: the client area could not show the portal of service #101: ';
    private const SERVICE_PAGE_LOGGED = 'Sign.net: the service page could not show the portal of service #101: ';

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../modules/servers/signnet/signnet.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
        Schema::ensure();
    }

    #[Test]
    public function whatTheCustomerIsNotToldIsLoggedAtMostOnceAnHour(): void
    {
        Capsule::schema()->drop(Schema::TOKENS);

        $states = [$this->openClientArea(), $this->openClientArea()];
        signnet_AdminServicesTabFields($this->params());

        self::assertSame(['Unavailable', 'Unavailable'], $states);
        self::assertCount(1, WhmcsFake::$activity);
        self::assertSame(self::CLIENT_ID, WhmcsFake::$activity[0]['userId']);
        $logged = WhmcsFake::activityMessages()[0];
        self::assertStringStartsWith(self::CLIENT_AREA_LOGGED . 'SQLSTATE', $logged);
        self::assertStringEndsWith('no such table: ' . Schema::TOKENS, $logged, 'The failed statement is left out.');

        Capsule::table(Schema::CACHE)->decrement('expires_at', 3_500);
        $this->openClientArea();

        self::assertCount(1, WhmcsFake::$activity, 'The hour is not over.');

        Capsule::table(Schema::CACHE)->decrement('expires_at', 101);
        $this->openClientArea();

        self::assertCount(2, WhmcsFake::$activity);
    }

    #[Test]
    public function aPortalSignNetCouldNotShowIsLoggedForTheClientAreaAlone(): void
    {
        $this->queueToken();
        $this->transport->queueError(429, 'too_many_requests', ['Retry-After' => '120']);
        $rateLimited = 'Sign.net is rate limiting these requests; try again in 120 seconds. (request ';

        $status = signnet_AdminServicesTabFields($this->params())['Portal status'];
        self::assertStringContainsString($rateLimited, $status, 'The service page says why itself.');
        self::assertSame([], WhmcsFake::$activity);

        $this->openClientArea();
        $this->openClientArea();

        self::assertCount(1, WhmcsFake::$activity);
        self::assertStringStartsWith(self::CLIENT_AREA_LOGGED . $rateLimited, WhmcsFake::activityMessages()[0]);
        self::assertSame([...self::FIRST_CALLS, 'GET ' . R::LABEL], $this->calls());
    }

    #[Test]
    public function eachServiceHasItsOwnHour(): void
    {
        $this->insertService(102, 'Active');
        Capsule::schema()->drop(Schema::SERVICES);

        $this->openClientArea();
        signnet_AdminServicesTabFields($this->params(['serviceid' => 102]));

        self::assertCount(2, WhmcsFake::$activity);
        self::assertStringStartsWith(self::CLIENT_AREA_LOGGED, WhmcsFake::activityMessages()[0]);
        self::assertStringStartsWith(
            str_replace('#101', '#102', self::SERVICE_PAGE_LOGGED),
            WhmcsFake::activityMessages()[1],
        );
    }

    #[Test]
    public function aFailureOfThePluginsOwnTablesIsLoggedToo(): void
    {
        Capsule::schema()->drop(Schema::SERVICES);
        Capsule::schema()->drop(Schema::CACHE);

        $fields = signnet_AdminServicesTabFields($this->params());

        self::assertStringStartsWith('Unavailable: SQLSTATE', $fields['Sign.net portal']);
        self::assertStringStartsWith(self::SERVICE_PAGE_LOGGED . 'SQLSTATE', WhmcsFake::activityMessages()[0]);
    }

    #[Test]
    public function aPageThatLoadsLogsNothing(): void
    {
        $this->queueToken();
        $this->transport->queueData(R::label());

        $this->openClientArea();
        signnet_AdminServicesTabFields($this->params());

        self::assertSame([], WhmcsFake::$activity);
    }

    /**
     * @return string The state the customer reads.
     */
    private function openClientArea(): string
    {
        return signnet_ClientArea($this->params())['templateVariables']['signnet']['stateLabel'];
    }
}
