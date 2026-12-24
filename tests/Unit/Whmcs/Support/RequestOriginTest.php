<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\Whmcs\Support\RequestOrigin;

final class RequestOriginTest extends TestCase
{
    #[Test]
    #[DataProvider('origins')]
    public function onlyTheServicesOwnPageCountsAsAnAdministratorsDecision(
        bool $isAdminArea,
        string $sapi,
        string $script,
        bool $isServicePage,
    ): void {
        self::assertSame($isServicePage, (new RequestOrigin($isAdminArea, $sapi, $script))->isServicePage());
    }

    /**
     * @return iterable<string, array{bool, string, string, bool}>
     */
    public static function origins(): iterable
    {
        yield 'the service page' => [true, 'fpm-fcgi', '/admin/clientsservices.php', true];
        yield 'the service page of a renamed admin folder' => [true, 'apache2handler', '/x7/clientsservices.php', true];
        yield 'the module queue' => [true, 'fpm-fcgi', '/admin/modulequeue.php', false];
        yield 'a payment recorded in the admin area' => [true, 'fpm-fcgi', '/admin/invoices.php', false];
        yield 'the cron, run over HTTP' => [true, 'cgi-fcgi', '/admin/cron.php', false];
        yield 'the cron, run from the command line' => [true, 'cli', 'cron.php', false];
        yield 'a script of that name run from the command line' => [true, 'cli', '/admin/clientsservices.php', false];
        yield 'a script of that name outside the admin area' => [false, 'fpm-fcgi', '/clientsservices.php', false];
        yield 'a script WHMCS does not name' => [true, 'fpm-fcgi', '', false];
    }

    #[Test]
    public function theCommandLineIsNeverTheServicePage(): void
    {
        self::assertFalse(RequestOrigin::ofThisRequest()->isServicePage());
    }
}
