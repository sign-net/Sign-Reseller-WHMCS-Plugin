<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Exception\TransportException;
use SignNet\Tests\Support\FakeMysqlConnection;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsSchema;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Patience;

final class ClientFactoryTest extends ModuleTestCase
{
    /**
     * @return iterable<string, array{string, bool, string, string}>
     */
    public static function serverRecords(): iterable
    {
        yield 'bare host over SSL' => ['api-app.sign.net', true, '', 'https://api-app.sign.net'];
        yield 'default SSL port' => ['api-app.sign.net', true, '443', 'https://api-app.sign.net'];
        yield 'custom port' => ['api-app.sign.net', true, '8443', 'https://api-app.sign.net:8443'];
        yield 'pasted URL with a path' => ['https://api-app.sign.net/', true, '', 'https://api-app.sign.net'];
        yield 'local backend over http' => ['http://localhost:8080', false, '', 'http://localhost:8080'];
    }

    #[Test]
    #[DataProvider('serverRecords')]
    public function itCallsTheApiAtTheServersAddress(string $hostname, bool $secure, string $port, string $origin): void
    {
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::quotaWithPlan());

        ClientFactory::fromParams($this->params([
            'serverhostname' => $hostname,
            'serversecure' => $secure,
            'serverport' => $port,
        ]))->getQuota();

        self::assertSame($origin . R::API . '/billing/quota', $this->transport->lastRequest()->url);
    }

    #[Test]
    public function itReadsTheKeyFromAStoredServerRecord(): void
    {
        $serverId = WhmcsSchema::insertServer(self::API_KEY, 'api.other.test');
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::quotaWithPlan());

        ClientFactory::fromServerId($serverId)->getQuota();

        $mint = $this->requestTo(R::TOKEN_CALL);
        self::assertSame('https://api.other.test/api/v1/auth/token', $mint->url);
        self::assertSame(self::API_KEY, self::bodyOf($mint)['api_key']);
    }

    /**
     * @return iterable<string, array{Patience, int}>
     */
    public static function waitsForAToken(): iterable
    {
        yield 'a command' => [Patience::Command, 15];
        yield 'the service page' => [Patience::OnePortal, 5];
        yield 'another page' => [Patience::Page, 5];
    }

    #[Test]
    #[DataProvider('waitsForAToken')]
    public function itWaitsForTheTokenAnotherRequestFetchesAsLongAsItMay(Patience $patience, int $seconds): void
    {
        $database = FakeMysqlConnection::open('whmcs', new \ArrayObject());
        $this->transport->queue(new TransportException('Operation timed out', true, timedOut: true));

        try {
            ClientFactory::fromParams($this->params(), $patience)->grantedScopes();
            self::fail('Expected the token call to fail.');
        } catch (TransportException) {
            self::assertSame([$seconds], $database->lockWaits);
        }
    }

    #[Test]
    public function itRefusesAServerWithoutAKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Password field');

        ClientFactory::fromParams($this->params(['serverpassword' => '']));
    }

    #[Test]
    public function itAsksForTheSecureSettingWhenTheApiWouldBeReachedOverHttp(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('tick the server\'s Secure setting');

        ClientFactory::fromParams($this->params(['serverhostname' => 'api-app.sign.net', 'serversecure' => '']));
    }

    #[Test]
    public function itRefusesAnUnknownServer(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ClientFactory::fromServerId(999);
    }
}
