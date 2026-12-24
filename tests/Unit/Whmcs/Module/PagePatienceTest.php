<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Exception\TransportException;
use SignNet\ResellerApi\Http\Request;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;

/**
 * How long a page and a command wait for a Sign.net that takes a call and does not answer it.
 */
final class PagePatienceTest extends ModuleTestCase
{
    private const READ = 'GET ' . R::LABEL;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../modules/servers/signnet/signnet.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->usageWasJustRead();
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
    }

    /**
     * @return iterable<string, array{callable-string, int}>
     */
    public static function whatSomeoneWaitsFor(): iterable
    {
        yield 'the client area' => ['signnet_ClientArea', 10];
        yield 'the service page' => ['signnet_AdminServicesTabFields', 25];
        yield 'the customer\'s "Check again"' => ['signnet_checkDomain', 25];
    }

    /**
     * @param callable-string $function
     */
    #[Test]
    #[DataProvider('whatSomeoneWaitsFor')]
    public function someoneWaitingWaitsBrieflyAndOnce(string $function, int $seconds): void
    {
        $this->queueToken();
        $this->transport->queue(self::timedOut());

        $function($this->params());

        self::assertSame([[5, $seconds]], $this->waitsFor(self::READ));
    }

    #[Test]
    public function aPageThatGaveUpShowsWhatWhmcsKnows(): void
    {
        $this->queueToken();
        $this->transport->queue(self::timedOut());

        $portal = signnet_ClientArea($this->params())['templateVariables']['signnet'];
        $fields = signnet_AdminServicesTabFields($this->params());

        self::assertSame(['Unavailable', R::HOST], [$portal['stateLabel'], $portal['hostname']]);
        self::assertStringContainsString(R::HOST, $fields['Sign.net portal']);
        self::assertStringContainsString('Operation timed out', $fields['Portal status']);
        self::assertCount(1, $this->requestsTo(self::READ), 'The next page does not wait again.');
    }

    #[Test]
    public function aPageThatGetsNoAccessTokenInTimeAsksForNothingElse(): void
    {
        $this->transport->queue(self::timedOut(false));

        signnet_ClientArea($this->params());

        self::assertSame([R::TOKEN_CALL], $this->calls());
        self::assertSame([[5, 10]], $this->waitsFor(R::TOKEN_CALL));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function serversOfAProduct(): iterable
    {
        yield 'its own' => [[]];
        yield 'none, so the addon\'s' => [['serverhostname' => '']];
    }

    /**
     * @param array<string, mixed> $server
     */
    #[Test]
    #[DataProvider('serversOfAProduct')]
    public function theProductsPackageChoicesAreWaitedForBrieflyAndOnce(array $server): void
    {
        $this->queueToken();
        $this->transport->queue(self::timedOut());

        try {
            signnet_PackageLoader($this->params($server));
            self::fail('Expected the loader to say why there are no choices.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('Operation timed out', $exception->getMessage());
        }

        self::assertSame([[5, 10]], $this->waitsFor(R::PACKAGES_CALL));
    }

    #[Test]
    public function testConnectionWaitsBrieflyAndOnce(): void
    {
        $this->queueToken();
        $this->transport->queue(self::timedOut());

        $answer = signnet_TestConnection($this->params());

        self::assertFalse($answer['success']);
        self::assertStringContainsString('Operation timed out', $answer['error']);
        self::assertSame([[5, 10]], $this->waitsFor(R::QUOTA_CALL));
    }

    #[Test]
    public function aCommandIsGivenItsTimeAndAsksAgain(): void
    {
        $this->queueToken();
        $this->transport->queue(self::timedOut());
        $this->transport->queueData(R::label());

        self::assertSame('success', signnet_refresh($this->params()));
        self::assertSame([[10, 30], [10, 30]], $this->waitsFor(self::READ));
    }

    private static function timedOut(bool $requestSent = true): TransportException
    {
        return new TransportException('Operation timed out', $requestSent, timedOut: true);
    }

    /**
     * @return list<array{int, int}> How many seconds each request for $call might take to connect, and in all.
     */
    private function waitsFor(string $call): array
    {
        return array_map(
            static fn (Request $request): array => [$request->connectTimeoutSeconds, $request->timeoutSeconds],
            $this->requestsTo($call),
        );
    }
}
