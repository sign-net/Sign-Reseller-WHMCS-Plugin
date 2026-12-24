<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Provisioning;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\ResellerClient;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Tests\Support\WhmcsSchema;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Provisioning\TerminationService;
use WHMCS\Database\Capsule;

final class TerminationServiceTest extends ModuleTestCase
{
    private const FOUND_DELETED = 'Sign.net: portal sign.acme.test (tenant ' . R::TENANT_ID . ') of service #101 was '
        . 'found already deleted in Sign.net.';

    private ServiceRepository $links;

    protected function setUp(): void
    {
        parent::setUp();
        $this->links = new ServiceRepository();
        $this->links->save(new ServiceLink(
            self::SERVICE_ID,
            $this->serverId,
            R::TENANT_ID,
            'sign.acme.test',
            state: ServiceLink::STATE_ACTIVE,
        ));
    }

    #[Test]
    public function aServiceThatNeverHadAPortalHasNothingToDelete(): void
    {
        Capsule::table(Schema::SERVICES)->delete();

        self::assertSame('success', $this->service()->terminate($this->params()));
        self::assertSame([], $this->calls());
    }

    #[Test]
    public function aPortalIsDeletedOnlyAfterACancellationRequest(): void
    {
        $refused = $this->service()->terminate($this->params());
        $callsBefore = $this->calls();
        $refusedLink = $this->link();
        Capsule::table('tblcancelrequests')->insert(['relid' => self::SERVICE_ID, 'reason' => 'Moving on']);
        $this->queueToken();
        $this->transport->queueData(['status' => 'deprovisioned']);
        $deleted = $this->service()->terminate($this->params());

        self::assertSame(
            'Not deleted: deleting a portal is permanent, and this product does it only after the client asks to '
                . 'cancel. This service has no cancellation request. To delete the portal anyway, click "Allow '
                . 'deletion", then run Terminate within an hour.',
            $refused,
        );
        self::assertSame([], $callsBefore, 'Sign.net was not asked to delete it.');
        self::assertSame([ServiceLink::STATE_ACTIVE, $refused], [$refusedLink->state, $refusedLink->lastError]);
        self::assertSame('success', $deleted);
        self::assertSame([...self::FIRST_CALLS, 'DELETE ' . R::LABEL], $this->calls());
        self::assertSame(ServiceLink::STATE_TERMINATED, $this->link()->state);
        self::assertNull($this->link()->lastError);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function registrationDates(): iterable
    {
        yield 'registered before the client asked' => ['2026-01-15'];
        yield 'registered the day the client asked' => ['2026-06-30'];
        yield 'without a registration date' => ['0000-00-00'];
    }

    #[Test]
    #[DataProvider('registrationDates')]
    public function aRequestMadeSinceTheServiceWasRegisteredIsTheClients(string $registeredOn): void
    {
        $this->registerServiceAndAskToCancelIt($registeredOn, '2026-06-30 09:30:00');
        $this->queueToken();
        $this->transport->queueData(['status' => 'deprovisioned']);

        self::assertSame('success', $this->service()->terminate($this->params()));
    }

    #[Test]
    public function aRequestFromBeforeTheServiceWasRegisteredIsADeletedServicesWithTheSameId(): void
    {
        $this->registerServiceAndAskToCancelIt('2026-07-01', '2026-06-30 23:59:59');

        $result = $this->service()->terminate($this->params());

        self::assertStringStartsWith('Not deleted:', $result);
        self::assertSame([], $this->calls());
    }

    #[Test]
    public function aRequestTheServicesLastPortalWasDeletedForDoesNotDeleteItsNextOne(): void
    {
        $this->registerServiceAndAskToCancelIt('2026-01-15', '2026-06-30 09:30:00');
        $this->queueToken();
        $this->transport->queueData(['status' => 'deprovisioned']);
        $this->service()->terminate($this->params());
        $next = $this->link()->forNewPortal()->with(['tenantId' => 'tenant-2', 'state' => ServiceLink::STATE_ACTIVE]);
        $this->links->save($next);
        $this->askToCancel(date('Y-m-d 23:59:59'));

        $refused = $this->service()->terminate($this->params());
        $this->askToCancel(date('Y-m-d 00:00:00', time() + 86400));
        $this->transport->queueData(['status' => 'deprovisioned']);
        $deleted = $this->service()->terminate($this->params());

        self::assertSame(
            'Not deleted: deleting a portal is permanent, and this product does it only after the client asks to '
                . 'cancel. This service has no cancellation request made after ' . date('Y-m-d') . ', when its last '
                . 'portal was deleted. To delete the portal anyway, click "Allow deletion", then run Terminate within '
                . 'an hour.',
            $refused,
        );
        self::assertSame('success', $deleted);
        self::assertSame(
            [...self::FIRST_CALLS, 'DELETE ' . R::LABEL, 'DELETE ' . R::LABELS . '/tenant-2'],
            $this->calls(),
        );
    }

    #[Test]
    public function anotherServicesCancellationRequestDeletesNothing(): void
    {
        Capsule::table('tblcancelrequests')->insert(['relid' => 202, 'reason' => 'Moving on']);

        self::assertStringStartsWith('Not deleted: ', $this->service()->terminate($this->params()));
        self::assertSame([], $this->calls());
    }

    #[Test]
    public function aProductThatNeverDeletesDoesNotDeleteAfterACancellationRequestEither(): void
    {
        Capsule::table('tblcancelrequests')->insert(['relid' => self::SERVICE_ID, 'reason' => 'Moving on']);

        $result = $this->service()->terminate($this->params(['configoption3' => 'never']));

        self::assertSame(
            'Not deleted: deleting a portal is permanent, and this product never does it on its own. To delete the '
                . 'portal, click "Allow deletion", then run Terminate within an hour.',
            $result,
        );
        self::assertSame($result, $this->link()->lastError);
        self::assertSame([], $this->calls());
    }

    #[Test]
    public function aProductThatAlwaysDeletesNeedsNoCancellationRequest(): void
    {
        $this->queueToken();
        $this->transport->queueData(['status' => 'deprovisioned']);

        self::assertSame('success', $this->service()->terminate($this->params(['configoption3' => 'always'])));
        self::assertSame(ServiceLink::STATE_TERMINATED, $this->link()->state);
    }

    #[Test]
    #[DataProvider('protectingSettings')]
    public function anAdministratorCanAllowOneDeletion(string $termination): void
    {
        $this->links->save($this->link()->with(['deletionAllowedAt' => time() - 3500]));
        $this->queueToken();
        $this->transport->queueError(503, 'server_error');
        $this->transport->queueData(['status' => 'deprovisioned']);
        $params = $this->params(['configoption3' => $termination]);

        $unanswered = $this->service()->terminate($params);
        $deleted = $this->service()->terminate($params);

        self::assertNotSame('success', $unanswered);
        self::assertSame('success', $deleted, 'A Terminate that deleted nothing leaves the permission.');
        self::assertNull($this->link()->deletionAllowedAt);
    }

    #[Test]
    #[DataProvider('protectingSettings')]
    public function thatPermissionLastsAnHour(string $termination): void
    {
        $this->links->save($this->link()->with(['deletionAllowedAt' => time() - 3601]));

        $result = $this->service()->terminate($this->params(['configoption3' => $termination]));

        self::assertStringStartsWith('Not deleted: ', $result);
        self::assertSame([], $this->calls());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function protectingSettings(): iterable
    {
        yield 'only after a cancellation request' => ['cancel_requests'];
        yield 'never' => ['never'];
    }

    #[Test]
    public function terminatingAPortalThatIsAlreadyGoneSucceeds(): void
    {
        $this->queueToken();
        $this->transport->queueError(404, 'account_gone');

        self::assertSame('success', $this->service()->terminate($this->params(['configoption3' => 'always'])));
        self::assertSame(ServiceLink::STATE_TERMINATED, $this->link()->state);
        self::assertSame([self::FOUND_DELETED], WhmcsFake::activityMessages());
    }

    #[Test]
    public function terminatingAPortalOfAnotherResellerIsReported(): void
    {
        $this->queueToken();
        $this->transport->queueError(403, 'forbidden');
        $this->transport->queueData(R::dashboard());

        $result = $this->service()->terminate($this->params(['configoption3' => 'always']));

        self::assertStringStartsWith(
            'Sign.net refused: this is not in the reseller account the server\'s API key belongs to.',
            $result,
        );
        self::assertSame(ServiceLink::STATE_ACTIVE, $this->link()->state);
    }

    #[Test]
    public function aKeyThatCannotDeleteIsToldSoWithoutLookingForThePortal(): void
    {
        $this->queueToken();
        $this->transport->queueError(403, 'insufficient_scope');

        $result = $this->service()->terminate($this->params(['configoption3' => 'always']));

        self::assertStringContainsString('lacks a scope', $result);
        self::assertSame([...self::FIRST_CALLS, 'DELETE ' . R::LABEL], $this->calls());
        self::assertSame(ServiceLink::STATE_ACTIVE, $this->link()->state);
    }

    #[Test]
    #[DataProvider('linksWithoutALivePortal')]
    public function aServiceWithoutALivePortalHasNothingToDelete(ServiceLink $link): void
    {
        $this->links->save($link);

        self::assertSame('success', $this->service()->terminate($this->params()));
        self::assertSame([], $this->calls());
    }

    /**
     * @return iterable<string, array{ServiceLink}>
     */
    public static function linksWithoutALivePortal(): iterable
    {
        $link = new ServiceLink(self::SERVICE_ID, 1, R::TENANT_ID, 'sign.acme.test');
        yield 'its portal was deleted' => [$link->withDeletedPortal()];
        yield 'its portal was unlinked' => [$link->with([
            'tenantId' => null,
            'state' => ServiceLink::STATE_UNLINKED,
        ])];
        yield 'its order was refused' => [$link->with([
            'tenantId' => null,
            'attemptState' => ServiceLink::ATTEMPT_FAILED,
        ])];
    }

    #[Test]
    public function anUnansweredCallThatMadeNoPortalLeavesNothingToDelete(): void
    {
        $this->saveUnansweredCall(time() - 900);
        $this->queueToken();
        $this->transport->queueData(R::labels(['t-other' => 'sign.other.test']));

        $result = $this->service()->terminate($this->params());

        self::assertSame('success', $result);
        self::assertSame([...self::FIRST_CALLS, 'GET ' . R::LABELS], $this->calls(), 'Nothing is made to find out.');
        $link = $this->link();
        self::assertSame(
            [ServiceLink::ATTEMPT_NONE, null, null],
            [$link->attemptState, $link->attemptAt, $link->lastError],
        );
        self::assertSame(
            ['Sign.net: the unanswered provisioning call of service #101 made no portal, so there was none to delete.'],
            WhmcsFake::activityMessages(),
        );
    }

    #[Test]
    public function thePortalAnUnansweredCallMadeIsDeletedWhenTheProductLetsIt(): void
    {
        $this->saveUnansweredCall(time() - 60);
        Capsule::table('tblcancelrequests')->insert(['relid' => self::SERVICE_ID, 'reason' => 'Moving on']);
        $this->queueToken();
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::labelCreatedAt(time() - 50));
        $this->transport->queueData(['status' => 'deprovisioned']);

        $result = $this->service()->terminate($this->params());

        self::assertSame('success', $result);
        self::assertSame('DELETE ' . R::LABEL, $this->calls()[count($this->calls()) - 1]);
        self::assertSame(
            [ServiceLink::STATE_TERMINATED, ServiceLink::ATTEMPT_NONE, R::TENANT_ID],
            [$this->link()->state, $this->link()->attemptState, $this->link()->tenantId],
        );
    }

    #[Test]
    public function thePortalAnUnansweredCallMadeIsOnlyLinkedWhenTheProductProtectsIt(): void
    {
        $this->saveUnansweredCall(time() - 60);
        $this->queueToken();
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::labelCreatedAt(time() - 50));

        $result = $this->service()->terminate($this->params());

        self::assertStringStartsWith('Not deleted: ', $result);
        self::assertNotContains('DELETE ' . R::LABEL, $this->calls());
        $link = $this->link();
        self::assertSame([R::TENANT_ID, $result], [$link->tenantId, $link->lastError]);
        self::assertTrue($link->isLive(), 'The service page and "Allow deletion" have a portal to work with.');
    }

    #[Test]
    public function aFailedDeletionOfThatPortalLeavesNoWordOfTheLostAnswer(): void
    {
        $this->saveUnansweredCall(time() - 60);
        $this->queueToken();
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::labelCreatedAt(time() - 50));
        $this->transport->queueError(500, 'server_error');

        $result = $this->service()->terminate($this->params(['configoption3' => 'always']));

        self::assertNotSame('success', $result);
        self::assertSame([R::TENANT_ID, null], [$this->link()->tenantId, $this->link()->lastError]);
    }

    /**
     * @param int $firstCallAt When the first of the service's unanswered calls was sent.
     * @param int $lastCallAt When the latest one was.
     */
    #[Test]
    #[DataProvider('callsThatMayStillBeRunning')]
    public function aCallThatMayStillMakeAPortalKeepsTheServiceInDoubt(int $firstCallAt, int $lastCallAt): void
    {
        $this->saveUnansweredCall($firstCallAt, $lastCallAt);
        $this->queueToken();
        $this->transport->queueData(R::labels());
        $this->transport->queueData(R::labels());

        $result = $this->service()->terminate($this->params());

        self::assertSame(
            'An earlier provisioning call for this service was never answered, and it may still make a portal on '
                . 'sign.acme.test. Run Terminate again after ' . gmdate('Y-m-d H:i', $lastCallAt + 600)
                . ' UTC: it looks for that portal first.',
            $result,
        );
        self::assertSame(ServiceLink::ATTEMPT_UNKNOWN, $this->link()->attemptState);
        self::assertSame($result, $this->service()->terminate($this->params()), 'The wait does not start again.');
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function callsThatMayStillBeRunning(): iterable
    {
        yield 'one call' => [time() - 300, time() - 299];
        yield 'a second, long after the first' => [time() - 7200, time() - 299];
    }

    #[Test]
    public function aCallSentWithAnotherServerKeepsTheServiceInDoubt(): void
    {
        $this->saveUnansweredCall(time() - 7200);

        $result = $this->service()->terminate(
            $this->params(['serverid' => WhmcsSchema::insertServer(self::API_KEY)]),
        );

        self::assertSame(
            'An earlier provisioning call for this service was never answered, and it was sent with another server: '
                . 'Sign.net. Set the service\'s Server back to that one and run Terminate again: it looks for the '
                . 'portal that call may have made.',
            $result,
        );
        self::assertSame([], $this->calls());
        self::assertSame(ServiceLink::ATTEMPT_UNKNOWN, $this->link()->attemptState);
    }

    #[Test]
    public function aPortalThatMayBeTheCallsIsLeftToTheAdministrator(): void
    {
        $this->saveUnansweredCall(time() - 900);
        $this->queueToken();
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::labelCreatedAt(time() - 800, 'someone@else.test'));

        $result = $this->service()->terminate($this->params(['configoption3' => 'always']));

        self::assertStringContainsString('may be the one it made, though nothing confirms it', $result);
        self::assertNotContains('DELETE ' . R::LABEL, $this->calls());
        self::assertSame(ServiceLink::ATTEMPT_UNKNOWN, $this->link()->attemptState);
    }

    #[Test]
    public function thePortalIsLookedForAgainWhenSignNetCouldNotBeAsked(): void
    {
        $this->saveUnansweredCall(time() - 900);
        $this->queueToken();
        $this->transport->queueError(500, 'server_error');

        $result = $this->service()->terminate($this->params());

        self::assertStringStartsWith(
            'An earlier provisioning call for this service was never answered, so a portal may exist, and looking for '
                . 'it failed. Run Terminate again later to look once more. Details: ',
            $result,
        );
        self::assertSame(ServiceLink::ATTEMPT_UNKNOWN, $this->link()->attemptState);
    }

    private function saveUnansweredCall(int $firstCallAt, ?int $lastCallAt = null): void
    {
        $this->links->save(new ServiceLink(
            self::SERVICE_ID,
            $this->serverId,
            hostname: 'sign.acme.test',
            ownerEmail: 'ada@acme.test',
            attemptState: ServiceLink::ATTEMPT_UNKNOWN,
            attemptAt: $firstCallAt,
            lastError: 'Sign.net did not confirm that the portal was created.',
            lastAttemptAt: $lastCallAt ?? $firstCallAt,
        ));
    }

    private function registerServiceAndAskToCancelIt(string $registeredOn, string $askedAt): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->update(['regdate' => $registeredOn]);
        $this->askToCancel($askedAt);
    }

    private function askToCancel(string $askedAt): void
    {
        Capsule::table('tblcancelrequests')
            ->insert(['relid' => self::SERVICE_ID, 'date' => $askedAt, 'reason' => 'Moving on']);
    }

    private function service(): TerminationService
    {
        return new TerminationService(
            fn (): ResellerClient => ClientFactory::fromParams($this->params()),
            $this->links,
        );
    }

    private function link(): ServiceLink
    {
        $link = $this->links->find(self::SERVICE_ID);
        self::assertNotNull($link);

        return $link;
    }
}
