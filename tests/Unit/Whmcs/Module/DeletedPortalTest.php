<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Exception\TransportException;
use SignNet\ResellerApi\Model\PrivateLabelSummary;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Whmcs\Admin\Dashboard\AttentionItem;
use SignNet\Whmcs\Admin\Dashboard\AttentionList;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Provisioning\PortalDeletion;
use SignNet\Whmcs\Provisioning\ProvisionService;
use WHMCS\Database\Capsule;

/**
 * What the module's commands do for a service whose portal was deleted in Sign.net: Sign.net never brings
 * one back, so Create gives the service a new one.
 */
final class DeletedPortalTest extends ModuleTestCase
{
    private const OLD_TENANT = 'feedfeedfeedfeedfeedfeedfeedfeed';
    private const ASSIGNMENT_CALL = 'GET ' . R::LABEL . '/package';

    private ServiceRepository $links;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../modules/servers/signnet/signnet.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->links = new ServiceRepository();
        $this->insertService(self::SERVICE_ID, 'Active');
    }

    #[Test]
    public function createGivesTheServiceANewPortal(): void
    {
        $this->saveDeletedPortal([
            'domainSetup' => ['attached' => true, 'verified' => true, 'records' => [], 'note' => null],
        ]);
        $this->queueToken();
        $this->transport->queueData(R::quota());
        $this->transport->queueData(R::package());
        $this->transport->queueData(R::provisioned(R::assigned()));

        self::assertSame('success', signnet_CreateAccount($this->params(['domain' => 'new.acme.test'])));

        $link = $this->link();
        self::assertSame([R::TENANT_ID, ServiceLink::STATE_ACTIVE], [$link->tenantId, $link->state]);
        self::assertFalse($link->domainSetup['verified'] ?? null, 'Nothing is kept of the old portal\'s domain.');
    }

    #[Test]
    public function anAddressTheOldPortalKeptCanBeChangedForAFreeOne(): void
    {
        $this->saveDeletedPortal();
        $this->queueToken();
        $this->transport->queueData(R::quota());
        $this->transport->queueData(R::package());
        $this->transport->queueError(400, 'host_taken');
        $this->transport->queueData(R::quota());
        $this->transport->queueData(R::package());
        $this->transport->queueData(R::provisioned(R::assigned()));

        $refused = signnet_CreateAccount($this->params());
        $created = signnet_CreateAccount($this->params(['customfields' => ['Portal address' => 'new.acme.test']]));

        self::assertStringStartsWith('sign.acme.test is already in use on Sign.net', $refused);
        self::assertSame('success', $created);
        self::assertSame([R::TENANT_ID, 'new.acme.test'], [$this->link()->tenantId, $this->link()->hostname]);
        self::assertNotContains('GET ' . R::LABELS . '/' . self::OLD_TENANT . '/package', $this->calls());
    }

    #[Test]
    public function theNewPortalIsFoundWhenTheAnswerToItsCallIsLost(): void
    {
        $this->saveDeletedPortal();
        $this->queueToken();
        $this->transport->queueData(R::quota());
        $this->transport->queueData(R::package());
        $this->transport->queue(new TransportException('Operation timed out', true));
        $this->transport->queueData(R::labels());
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::labelCreatedAt(time()));
        $this->transport->queueData(R::assignment('pkg-1'));

        $lost = signnet_CreateAccount($this->params());

        self::assertStringStartsWith('Sign.net did not confirm that the portal was created.', $lost);
        self::assertSame('success', signnet_CreateAccount($this->params()));
        self::assertSame(R::TENANT_ID, $this->link()->tenantId);
        self::assertCount(1, $this->requestsTo(R::PROVISION_CALL), 'No second portal.');
    }

    #[Test]
    public function aCallSignNetRefusedForNowIsMadeAgainByTheNextCreate(): void
    {
        $this->saveDeletedPortal();
        $this->queueToken();
        $this->transport->queueData(R::quota());
        $this->transport->queueData(R::package());
        $this->transport->queueError(429, 'too_many_requests');
        $this->transport->queueData(R::quota());
        $this->transport->queueData(R::package());
        $this->transport->queueData(R::provisioned(R::assigned()));

        self::assertStringStartsWith('Sign.net is rate limiting', signnet_CreateAccount($this->params()));
        self::assertSame('success', signnet_CreateAccount($this->params()));
        self::assertSame(R::TENANT_ID, $this->link()->tenantId);
    }

    #[Test]
    public function theNewPortalIsLookedForOnTheServerItWasMadeOn(): void
    {
        $this->saveDeletedPortal(['serverId' => $this->serverId + 1]);
        $this->queueToken();
        $this->transport->queueData(R::quota());
        $this->transport->queueData(R::package());
        $this->transport->queueData(R::provisioned(R::assigned()));
        signnet_CreateAccount($this->params());
        Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->delete();

        $portal = PrivateLabelSummary::fromArray(R::labels([R::TENANT_ID => 'sign.acme.test'])['privateLabels'][0]);
        $items = (new AttentionList())->build([$this->serverId => [$portal], $this->serverId + 1 => []], []);

        self::assertSame(
            ['WHMCS service deleted, portal still live'],
            array_map(static fn (AttentionItem $item): string => $item->problem, $items),
        );
    }

    #[Test]
    public function aNewPortalThatIsHeldNamesTheOldOneNoLonger(): void
    {
        $this->saveDeletedPortal();
        $this->queueToken();
        $this->transport->queueData(R::quota(['seats' => 0]));
        $this->transport->queueData(R::package());

        $held = signnet_CreateAccount($this->params());

        self::assertStringStartsWith(ProvisionService::HELD_PREFIX, $held);
        self::assertSame([null, ServiceLink::STATE_PENDING], [$this->link()->tenantId, $this->link()->state]);
        self::assertStringStartsWith(
            'Not provisioned yet.',
            signnet_AdminServicesTabFields($this->params())['Sign.net portal'],
        );
    }

    #[Test]
    public function approvingANewPortalThatIsHeldRunsCreateThoughTheServiceIsActive(): void
    {
        $this->links->save(new ServiceLink(
            self::SERVICE_ID,
            $this->serverId,
            hostname: 'sign.acme.test',
            packageState: ServiceLink::PACKAGE_HELD,
        ));
        WhmcsFake::$apiHandlers['ModuleCreate'] = static fn (array $values): array => ['result' => 'success'];

        self::assertSame('success', signnet_approveOverAllowance($this->params()));
        self::assertSame(
            [['command' => 'ModuleCreate', 'values' => ['serviceid' => self::SERVICE_ID]]],
            WhmcsFake::$apiCalls,
        );
    }

    #[Test]
    public function createThatFindsThePortalDeletedMakesANewOneOnlyWhenRunAgain(): void
    {
        $this->linkPortal();
        $this->queueToken();
        $this->transport->queueError(404, 'account_gone');

        self::assertSame(PortalDeletion::MESSAGE, signnet_CreateAccount($this->params()));
        self::assertSame([...self::FIRST_CALLS, self::ASSIGNMENT_CALL], $this->calls());

        $this->transport->queueData(R::quota());
        $this->transport->queueData(R::package());
        $this->transport->queueData(R::provisioned(R::assigned()));

        self::assertSame('success', signnet_CreateAccount($this->params()));
        self::assertTrue($this->link()->isLive());
    }

    #[Test]
    public function changingThePackageSaysTheServiceHasNoPortal(): void
    {
        $this->linkPortal();
        $this->queueToken();
        $this->transport->queueError(404, 'account_gone');

        $first = signnet_ChangePackage($this->params());
        $calls = $this->calls();
        $second = signnet_ChangePackage($this->params());

        self::assertSame([PortalDeletion::MESSAGE, PortalDeletion::MESSAGE], [$first, $second]);
        self::assertSame($calls, $this->calls(), 'Sign.net is not asked about it again.');
        self::assertSame([
            'Sign.net: portal sign.acme.test (tenant ' . R::TENANT_ID . ') of service #101 was found already deleted '
                . 'in Sign.net.',
        ], WhmcsFake::activityMessages());
    }

    #[Test]
    public function createAfterOneThatVersionOneSawFailMakesANewPortal(): void
    {
        $this->saveLinkOfVersionOne(ServiceLink::ATTEMPT_FAILED);
        $this->queueToken();
        $this->transport->queueData(R::quota());
        $this->transport->queueData(R::package());
        $this->transport->queueData(R::provisioned(R::assigned()));

        self::assertSame('success', signnet_CreateAccount($this->params()));
        self::assertSame([R::TENANT_ID, true], [$this->link()->tenantId, $this->link()->isLive()]);
    }

    #[Test]
    public function createAfterOneThatVersionOneGotNoAnswerToLooksForItsPortalFirst(): void
    {
        $this->saveLinkOfVersionOne(ServiceLink::ATTEMPT_UNKNOWN);
        $this->queueToken();
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::labelCreatedAt(time()));
        $this->transport->queueData(R::assignment());

        self::assertSame('success', signnet_CreateAccount($this->params()));
        self::assertSame(R::TENANT_ID, $this->link()->tenantId);
        self::assertSame([], $this->requestsTo(R::PROVISION_CALL), 'A second portal would have been one too many.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function statesVersionOneLeftAnUnansweredCallIn(): iterable
    {
        yield 'by Create' => [ServiceLink::STATE_PENDING];
        yield 'by Create, and Terminate after it' => [ServiceLink::STATE_TERMINATED];
    }

    #[Test]
    #[DataProvider('statesVersionOneLeftAnUnansweredCallIn')]
    public function terminateAfterOneThatVersionOneGotNoAnswerToDeletesThePortalItMade(string $state): void
    {
        $this->saveLinkOfVersionOne(ServiceLink::ATTEMPT_UNKNOWN, $state);
        $page = signnet_AdminServicesTabFields($this->params());
        $this->queueToken();
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::labelCreatedAt(time()));
        $this->transport->queueData(['status' => 'deprovisioned']);

        $answer = signnet_TerminateAccount($this->params(['configoption3' => 'always']));

        self::assertSame('Not provisioned yet. Portal address: sign.acme.test', $page['Sign.net portal']);
        self::assertStringContainsString('Run Create to find and link it.', $page['Needs attention']);
        self::assertSame('success', $answer);
        self::assertCount(1, $this->requestsTo('DELETE ' . R::LABEL), 'The portal deleted before is left alone.');
        self::assertSame([R::TENANT_ID, false], [$this->link()->tenantId, $this->link()->isLive()]);
    }

    #[Test]
    public function aLivePortalIsKeptWhateverBecameOfACallForOne(): void
    {
        $this->linkPortal();
        $this->links->save($this->link()->with(['attemptState' => ServiceLink::ATTEMPT_UNKNOWN]));

        self::assertSame([R::TENANT_ID, true], [$this->link()->tenantId, $this->link()->isLive()]);
    }

    #[Test]
    public function anotherPortalCanBeLinkedInItsPlace(): void
    {
        $this->saveDeletedPortal();
        $this->queueToken();
        $this->transport->queueData(R::labels([R::TENANT_ID => 'new.acme.test']));
        $this->transport->queueData(R::labelCreatedAt(time()));

        self::assertSame('success', signnet_linkPortal($this->params(['username' => R::TENANT_ID])));
        self::assertSame(
            [R::TENANT_ID, 'new.acme.test', ServiceLink::STATE_ACTIVE],
            [$this->link()->tenantId, $this->link()->hostname, $this->link()->state],
        );
    }

    #[Test]
    public function aPageReadBeforeCreateDoesNotUndoTheNewPortal(): void
    {
        $this->linkPortal();
        $stale = $this->link()->with(['tenantId' => self::OLD_TENANT]);

        $seen = (new PortalDeletion($this->links))->record($stale, self::CLIENT_ID);

        self::assertFalse($seen->isLive(), 'The page that asked is told its portal is gone.');
        self::assertSame(
            [R::TENANT_ID, ServiceLink::STATE_ACTIVE],
            [$this->link()->tenantId, $this->link()->state],
        );
        self::assertSame([], WhmcsFake::activityMessages());
    }

    /**
     * Service 101's link as version 1.1.0 left it when Create, run after Terminate, got no new portal: it still
     * names the deleted one.
     */
    private function saveLinkOfVersionOne(string $attemptState, string $state = ServiceLink::STATE_PENDING): void
    {
        $this->saveDeletedPortal([
            'state' => $state,
            'attemptState' => $attemptState,
            'attemptAt' => time() - 60,
        ]);
    }

    /**
     * Service 101's link to a portal since deleted, on sign.acme.test.
     *
     * @param array<string, mixed> $more ServiceLink properties.
     */
    private function saveDeletedPortal(array $more = []): void
    {
        $this->links->save((new ServiceLink(self::SERVICE_ID, $this->serverId))->with($more + [
            'tenantId' => self::OLD_TENANT,
            'hostname' => 'sign.acme.test',
            'ownerEmail' => 'ada@acme.test',
            'state' => ServiceLink::STATE_TERMINATED,
        ]));
    }

    private function link(): ServiceLink
    {
        $link = $this->links->find(self::SERVICE_ID);
        self::assertNotNull($link);

        return $link;
    }
}
