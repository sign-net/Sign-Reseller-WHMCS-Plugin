<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Provisioning;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Provisioning\HostnameClaims;
use SignNet\Whmcs\Provisioning\UnansweredCall;
use WHMCS\Database\Capsule;

final class HostnameClaimsTest extends DatabaseTestCase
{
    private const HOST = 'sign.acme.test';
    private const SERVICE_ID = 55;
    private const ORDER_ID = 640;

    /**
     * @return iterable<string, array{array<string, mixed>, string|null, bool, bool}>
     */
    public static function links(): iterable
    {
        $deleted = ['tenantId' => 't-55', 'state' => ServiceLink::STATE_TERMINATED];

        yield 'a live portal' => [
            ['tenantId' => 't-55', 'state' => ServiceLink::STATE_ACTIVE], 'Active', true, true,
        ];
        yield 'a live portal whose service was deleted' => [
            ['tenantId' => 't-55', 'state' => ServiceLink::STATE_SUSPENDED], null, false, true,
        ];
        yield 'an order waiting for its portal' => [[], 'Pending', true, true];
        yield 'an order that was cancelled' => [[], 'Cancelled', false, false];
        yield 'an order that was deleted' => [[], null, false, false];
        yield 'an earlier order whose service id WHMCS gave again' => [
            ['orderId' => self::ORDER_ID - 1], 'Pending', false, false,
        ];
        yield 'a call that may have made a portal' => [
            ['attemptState' => ServiceLink::ATTEMPT_UNKNOWN, 'attemptAt' => 1_900_000_000], 'Cancelled', true, true,
        ];
        yield 'a deleted service\'s call that may still be running' => [
            ['attemptState' => ServiceLink::ATTEMPT_UNKNOWN, 'attemptAt' => time()], null, true, true,
        ];
        yield 'a deleted portal whose domain was never connected' => [$deleted, 'Terminated', false, false];
        yield 'a deleted portal whose domain was connected' => [
            $deleted + ['domainSetup' => ['attached' => true, 'verified' => true, 'records' => [], 'note' => null]],
            'Terminated',
            false,
            true,
        ];
        yield 'a portal unlinked from its service' => [['state' => ServiceLink::STATE_UNLINKED], 'Active', false, true];
    }

    /**
     * @param array<string, mixed> $link ServiceLink properties.
     */
    #[Test]
    #[DataProvider('links')]
    public function itTellsWhoHoldsAnAddress(array $link, ?string $status, bool $isHeld, bool $isTaken): void
    {
        $this->save($link, $status);
        $claims = new HostnameClaims(new ServiceRepository());

        self::assertSame($isHeld ? self::SERVICE_ID : null, $claims->holder(self::HOST, 1, 101)?->serviceId);
        self::assertSame($isTaken, $claims->isTaken(self::HOST));
        self::assertFalse($claims->isTaken('other.acme.test'));
    }

    #[Test]
    public function anAddressIsHeldAgainstOtherServicesOfTheSameServer(): void
    {
        $this->save(['tenantId' => 't-55', 'state' => ServiceLink::STATE_ACTIVE], 'Active');
        $claims = new HostnameClaims(new ServiceRepository());

        self::assertNull($claims->holder(self::HOST, 1, self::SERVICE_ID), 'A service may use its own address.');
        self::assertNull($claims->holder(self::HOST, 2, 101), 'Another server is another Sign.net.');
        self::assertTrue($claims->isTaken(self::HOST), 'A cart does not know its order\'s server yet.');
    }

    #[Test]
    public function aDeletedServicesUnansweredCallFreesItsAddressOnceItCannotStillBeRunning(): void
    {
        $sentAt = time() - UnansweredCall::RUNNING_SECONDS;
        $this->save(['attemptState' => ServiceLink::ATTEMPT_UNKNOWN, 'attemptAt' => $sentAt], null);
        Capsule::table(Schema::SERVICES)->update(['updated_at' => $sentAt]);
        $claims = new HostnameClaims(new ServiceRepository());

        self::assertNull($claims->holder(self::HOST, 1, 101));
        self::assertFalse($claims->isTaken(self::HOST), 'Sign.net refuses the address if the call made a portal.');
    }

    /**
     * @param array<string, mixed> $link
     */
    private function save(array $link, ?string $status): void
    {
        if ($status !== null) {
            Capsule::table('tblhosting')->insert([
                'id' => self::SERVICE_ID,
                'userid' => 7,
                'orderid' => self::ORDER_ID,
                'domainstatus' => $status,
            ]);
        }
        (new ServiceRepository())->save((new ServiceLink(self::SERVICE_ID, 1))->with($link + [
            'hostname' => self::HOST,
            'orderId' => self::ORDER_ID,
        ]));
    }
}
