<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Whmcs\Admin\Dashboard\AttentionItem;
use SignNet\Whmcs\Admin\Dashboard\AttentionList;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use WHMCS\Database\Capsule;

/**
 * What the dashboard says of an order, or of a change to one, after WHMCS ran the module's commands for it.
 */
final class OrdersOnTheDashboardTest extends ModuleTestCase
{
    private const HELD = 'Order held: it would go over your Sign.net allowance';

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../modules/servers/signnet/signnet.php';
    }

    #[Test]
    public function anOrderHeldForAReturningCustomerIsListed(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal(ServiceLink::STATE_TERMINATED);

        $this->holdTheOrder();

        self::assertSame([self::HELD], $this->problems());
    }

    #[Test]
    #[DataProvider('endedStatuses')]
    public function aHeldOrderLeavesTheListOnceWhmcsEndsItsService(string $whmcsStatus): void
    {
        $this->insertService(self::SERVICE_ID, 'Pending');
        $this->holdTheOrder();
        self::assertSame([self::HELD], $this->problems());

        $this->setStatus($whmcsStatus);

        self::assertSame([], $this->problems());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function endedStatuses(): iterable
    {
        yield 'cancelled' => ['Cancelled'];
        yield 'terminated' => ['Terminated'];
        yield 'fraud' => ['Fraud'];
    }

    #[Test]
    public function anOrderSignNetRefusedLeavesTheListOnceWhmcsEndsItsService(): void
    {
        $this->insertService(self::SERVICE_ID, 'Pending');
        $this->queueToken();
        $this->transport->queueData(R::quota());
        $this->transport->queueData(R::package());
        $this->transport->queueError(400, 'host_taken');
        signnet_CreateAccount($this->params());
        self::assertSame(['Provisioning failed'], $this->problems());

        $this->setStatus('Cancelled');

        self::assertSame([], $this->problems());
    }

    #[Test]
    public function anOrderHeldEarlierIsListedWithWhatStopsItNow(): void
    {
        $this->insertService(self::SERVICE_ID, 'Pending');
        $this->holdTheOrder();

        signnet_CreateAccount($this->params(['configoption1' => '']));

        self::assertSame(['Provisioning failed'], $this->problems());
    }

    #[Test]
    public function anApprovedOrderIsNoLongerListedAsHeld(): void
    {
        $this->insertService(self::SERVICE_ID, 'Pending');
        $this->holdTheOrder();
        $this->transport->queueData(R::quota(['seats' => 4]));
        $this->transport->queueData(R::package('pkg-1', ['seats' => 10]));
        $this->transport->queueError(400, 'host_taken');

        signnet_approveOverAllowance($this->params());
        signnet_CreateAccount($this->params());

        self::assertSame(['Provisioning failed'], $this->problems());
    }

    #[Test]
    public function anOrderCanStillBeApprovedAfterARunThatFailed(): void
    {
        $this->insertService(self::SERVICE_ID, 'Pending');
        $this->holdTheOrder();
        signnet_CreateAccount($this->params(['configoption1' => '']));
        $this->transport->queueData(R::quota(['seats' => 4]));
        $this->transport->queueData(R::package('pkg-1', ['seats' => 10]));
        $this->transport->queueData(R::provisioned(R::assigned()));

        signnet_approveOverAllowance($this->params());

        self::assertSame('success', signnet_CreateAccount($this->params()));
    }

    #[Test]
    public function anApprovalIsUsedUpByARunThatCouldNotUseTheServer(): void
    {
        $this->insertService(self::SERVICE_ID, 'Pending');
        $this->holdTheOrder();
        signnet_approveOverAllowance($this->params());

        signnet_CreateAccount($this->params(['serverpassword' => '']));

        $this->transport->queueData(R::quota(['seats' => 4]));
        $this->transport->queueData(R::package('pkg-1', ['seats' => 10]));
        self::assertStringStartsWith('[signnet:held] ', signnet_CreateAccount($this->params()));
    }

    /**
     * @param array<string, mixed> $params What is wrong with the order.
     */
    #[Test]
    #[DataProvider('ordersNeverSent')]
    public function anOrderRefusedBeforeAnyCallIsListedUntilItGoesThrough(array $params, string $reason): void
    {
        $this->insertService(self::SERVICE_ID, 'Pending');

        self::assertSame($reason, signnet_CreateAccount($this->params($params)));

        self::assertSame([], $this->calls());
        $items = (new AttentionList())->build([], []);
        self::assertSame(['Provisioning failed'], $this->problems());
        self::assertSame([$reason], $items[0]->details);
        $this->queueToken();
        $this->transport->queueData(R::quota());
        $this->transport->queueData(R::package());
        $this->transport->queueData(R::provisioned(R::assigned()));
        self::assertSame('success', signnet_CreateAccount($this->params()));
        self::assertNotContains('Provisioning failed', $this->problems());
        self::assertSame($this->serverId, (new ServiceRepository())->find(self::SERVICE_ID)?->serverId);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function ordersNeverSent(): iterable
    {
        yield 'its product sells no package' => [
            ['configoption1' => ''],
            'Choose a Sign.net package in the product\'s Module Settings.',
        ];
        yield 'its client has no last name' => [
            ['clientsdetails' => ['firstname' => 'Ada', 'lastname' => '', 'email' => 'ada@acme.test']],
            'The client has no last name, which the portal owner needs.',
        ];
        yield 'it has no server' => [
            ['serverid' => 0, 'serverhostname' => '', 'serverpassword' => ''],
            'The Sign.net server has no hostname.',
        ];
        yield 'its server has no key' => [
            ['serverpassword' => ''],
            'The Sign.net server has no API key: enter the snk_ key in its Password field.',
        ];
    }

    #[Test]
    public function aReturningCustomersOrderRefusedBeforeAnyCallIsListedToo(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal(ServiceLink::STATE_TERMINATED);

        signnet_CreateAccount($this->params(['configoption1' => '']));

        self::assertSame(['Provisioning failed'], $this->problems());
    }

    #[Test]
    public function aPortalWhoseOrderIsRunAgainWithAMistakeStaysLinked(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();

        signnet_CreateAccount($this->params(['configoption1' => '']));
        signnet_CreateAccount($this->params(['serverpassword' => '']));

        self::assertTrue((new ServiceRepository())->find(self::SERVICE_ID)?->isLive());
    }

    #[Test]
    public function aChangeOfPackageThatFailsIsListedUntilThePlanIsApplied(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
        $this->queueToken();
        $this->transport->queueData(R::assignment('pkg-1'));
        $this->transport->queueData(R::quota());
        $this->transport->queueData(R::package('pkg-2', active: false));

        $failed = signnet_ChangePackage($this->params(['configoption1' => 'pkg-2']));

        self::assertSame('The package PKG-2 is archived in Sign.net.', $failed);
        $items = (new AttentionList())->build([], []);
        self::assertSame(['Package or add-ons not applied'], $this->problems());
        self::assertSame([$failed, 'Run Apply plan on the service.'], $items[0]->details);

        $this->transport->queueData(R::assignment('pkg-1'));
        self::assertSame('success', signnet_applyPlan($this->params()));
        self::assertSame([], $this->problems());
    }

    #[Test]
    public function aChangeToAProductWithoutAPackageIsListed(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();

        $failed = signnet_ChangePackage($this->params(['configoption1' => '']));

        self::assertSame('Choose a Sign.net package in the product\'s Module Settings.', $failed);
        self::assertSame(['Package or add-ons not applied'], $this->problems());
    }

    private function holdTheOrder(): void
    {
        $this->queueToken();
        $this->transport->queueData(R::quota(['seats' => 4]));
        $this->transport->queueData(R::package('pkg-1', ['seats' => 10]));

        self::assertStringStartsWith('[signnet:held] ', signnet_CreateAccount($this->params()));
    }

    private function setStatus(string $whmcsStatus): void
    {
        Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->update(['domainstatus' => $whmcsStatus]);
    }

    /**
     * @return list<string>
     */
    private function problems(): array
    {
        return array_map(
            static fn (AttentionItem $item): string => $item->problem,
            (new AttentionList())->build([], []),
        );
    }
}
