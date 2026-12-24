<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Hooks;

use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Whmcs\Db\Cache;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Hooks\AddressCheck;
use SignNet\Whmcs\Provisioning\DomainState;
use WHMCS\Database\Capsule;

final class AddressCheckTest extends ModuleTestCase
{
    private const PENDING = ['attached' => true, 'verified' => false, 'records' => [], 'note' => null];
    private const LIVE = ['attached' => true, 'verified' => true, 'records' => [], 'note' => null];

    #[Test]
    public function itNoticesThatAClientHasConnectedTheirPortal(): void
    {
        $this->portal(1);
        $this->queueToken();
        $this->transport->queueData(R::label(['domainSetup' => self::LIVE]));

        (new AddressCheck())->run();

        self::assertTrue(self::isReady(1));
        self::assertSame([...self::FIRST_CALLS, self::read(1)], $this->calls());
    }

    #[Test]
    public function itAsksAboutAPortalOnceAnHour(): void
    {
        $this->portal(1);
        $this->queueToken();
        $this->transport->queueData(R::label(['domainSetup' => self::PENDING]));
        $this->transport->queueData(R::label(['domainSetup' => self::LIVE]));

        (new AddressCheck())->run();
        (new AddressCheck())->run();
        self::assertCount(3, $this->calls(), 'The second run leaves it be.');
        Capsule::table(Schema::CACHE)->update(['expires_at' => time() - 1]);
        (new AddressCheck())->run();

        self::assertCount(4, $this->calls());
        self::assertTrue(self::isReady(1));
    }

    #[Test]
    public function itAsksOnlyAboutPortalsThatWaitForTheirDns(): void
    {
        $this->portal(1, ['domainSetup' => self::LIVE]);
        $this->portal(2, ['state' => ServiceLink::STATE_SUSPENDED]);
        $this->portal(3, ['state' => ServiceLink::STATE_TERMINATED]);
        $this->portal(4, ['state' => ServiceLink::STATE_PENDING, 'tenantId' => null]);

        (new AddressCheck())->run();

        self::assertSame([], $this->calls());
    }

    #[Test]
    public function eachRunAsksAboutFivePortalsAndTheNextAboutTheOthers(): void
    {
        foreach (range(1, 7) as $serviceId) {
            $this->portal($serviceId);
        }
        $this->queueToken();
        foreach (range(1, 7) as $ignored) {
            $this->transport->queueData(R::label(['domainSetup' => self::PENDING]));
        }

        (new AddressCheck())->run();
        $first = array_slice($this->calls(), 2);
        (new AddressCheck())->run();

        self::assertCount(5, $first);
        self::assertEqualsCanonicalizing(array_map(self::read(...), range(1, 7)), array_slice($this->calls(), 2));
    }

    #[Test]
    public function noPortalIsPassedOverForGood(): void
    {
        foreach (range(1, 6) as $serviceId) {
            $this->portal($serviceId);
        }
        $this->queueToken();
        foreach (range(1, 20) as $hour) {
            foreach (range(1, 5) as $ignored) {
                $this->transport->queueData(R::label(['domainSetup' => self::PENDING]));
            }
            (new AddressCheck())->run();
            Capsule::table(Schema::CACHE)->update(['expires_at' => time() - 1]);
        }

        $asked = array_values(array_unique(array_slice($this->calls(), 2)));
        self::assertEqualsCanonicalizing(array_map(self::read(...), range(1, 6)), $asked);
    }

    #[Test]
    public function itGoesOnPastAPortalThatIsGoneOrWhoseServerIs(): void
    {
        $this->portal(1);
        $this->portal(2);
        $this->portal(3);
        Capsule::table('tblhosting')->where('id', 3)->update(['server' => 99]);
        $this->queueToken();
        $this->transport->queueError(404, 'account_gone');
        $this->transport->queueData(R::label(['domainSetup' => self::LIVE]));

        (new AddressCheck())->run();

        self::assertEqualsCanonicalizing([...self::FIRST_CALLS, self::read(2), self::read(1)], $this->calls());
        self::assertTrue(self::isReady(1) || self::isReady(2));
        $states = Capsule::table(Schema::SERVICES)->pluck('state')->all();
        self::assertCount(1, array_keys($states, ServiceLink::STATE_TERMINATED, true), 'The deletion is recorded.');
    }

    #[Test]
    public function itAsksThroughTheServerTheServiceIsOnNow(): void
    {
        $this->portal(1, ['serverId' => 99]);
        $this->queueToken();
        $this->transport->queueData(R::label(['domainSetup' => self::LIVE]));

        (new AddressCheck())->run();

        self::assertTrue(self::isReady(1));
    }

    #[Test]
    public function itLeavesThePortalOfADeletedServiceAlone(): void
    {
        $this->portal(1);
        $this->portal(2);
        Capsule::table('tblhosting')->where('id', 1)->delete();
        Capsule::table('tblhosting')->where('id', 2)->update(['orderid' => 901]);

        (new AddressCheck())->run();

        self::assertSame([], $this->calls(), 'Neither the deleted service nor the newer one with its id wants it.');
    }

    #[Test]
    public function itStopsWhenSignNetCannotAnswer(): void
    {
        $this->portal(1);
        $this->portal(2);
        $this->queueToken();
        $this->transport->queueError(403, 'insufficient_scope');

        (new AddressCheck())->run();

        self::assertCount(3, $this->calls(), 'Two to start with, and one portal.');
    }

    #[Test]
    public function itWaitsWhileAPageRemembersThatSignNetCouldNotAnswer(): void
    {
        $this->portal(1);
        Cache::put('portal:' . $this->serverId . ':t-1', ['unavailable' => 'Sign.net is rate limiting.'], 60);

        (new AddressCheck())->run();

        self::assertSame([], $this->calls());
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function portal(int $serviceId, array $overrides = []): void
    {
        Capsule::table('tblhosting')->insert(['id' => $serviceId, 'server' => $this->serverId]);
        (new ServiceRepository())->save((new ServiceLink(
            serviceId: $serviceId,
            serverId: $this->serverId,
            tenantId: 't-' . $serviceId,
            hostname: 'sign-' . $serviceId . '.acme.test',
            state: ServiceLink::STATE_ACTIVE,
            domainSetup: self::PENDING,
        ))->with($overrides));
    }

    private static function isReady(int $serviceId): bool
    {
        return DomainState::isReady((new ServiceRepository())->find($serviceId)?->domainSetup);
    }

    private static function read(int $serviceId): string
    {
        return 'GET /console/' . R::SLUG . '/reseller/private-labels/t-' . $serviceId;
    }
}
