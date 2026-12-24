<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Provisioning;

use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use WHMCS\Database\Capsule;

/**
 * A portal nobody owns, as a provisioning call that broke off half way leaves it: Create and "Link existing
 * portal" make the client its owner.
 */
final class MissingOwnerTest extends ModuleTestCase
{
    /** The client's email address, once changed since the unanswered call gave ada@acme.test. */
    private const NEW_EMAIL = ['clientsdetails' => ['email' => 'ada.new@acme.test']];

    private ServiceRepository $links;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../modules/servers/signnet/signnet.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->links = new ServiceRepository();
        $this->insertService();
        $this->queueToken();
    }

    #[Test]
    public function createMakesTheClientTheOwnerBeforeItLinksThePortal(): void
    {
        $this->saveUnansweredAttempt();
        $this->queuePortalWithoutOwner();
        $this->transport->queueData(R::userAdded());
        $this->transport->queueData(R::assignment('pkg-1'));

        self::assertSame('success', signnet_CreateAccount($this->params(self::NEW_EMAIL)));

        self::assertSame([
            'email' => 'ada.new@acme.test',
            'firstName' => 'Ada',
            'lastName' => 'Lovelace',
            'isAdmin' => true,
        ], $this->bodySentTo(R::ADD_USER_CALL));
        self::assertSame([R::TENANT_ID, 'ada.new@acme.test'], [$this->link()->tenantId, $this->link()->ownerEmail]);
        self::assertContains(
            'Sign.net: the portal sign.acme.test had no owner, so the client was made its owner '
            . '(ada.new@acme.test). Sign.net emails them a link to set their password.',
            WhmcsFake::activityMessages(),
        );
    }

    #[Test]
    public function createLinksNoPortalItCouldNotGiveAnOwner(): void
    {
        $this->saveUnansweredAttempt();
        $this->queuePortalWithoutOwner();
        $this->transport->queueError(500, 'internal_server_error');

        $result = signnet_CreateAccount($this->params());

        self::assertStringStartsWith(
            'The portal sign.acme.test has no owner, and making the client its owner (ada@acme.test) failed, so '
            . 'this service was not linked to it. Try again. If that keeps failing, ask Sign.net to add an '
            . 'administrator to the portal, then click "Link existing portal". Details: Sign.net could not complete '
            . 'the request (HTTP 500).',
            $result,
        );
        self::assertSame(
            [null, ServiceLink::ATTEMPT_UNKNOWN, $result],
            [$this->link()->tenantId, $this->link()->attemptState, $this->link()->lastError],
        );
    }

    #[Test]
    public function theNextCreateLinksThePortalWhenOnlyTheAnswerToAddingTheClientWasLost(): void
    {
        $this->saveUnansweredAttempt();
        $this->queuePortalWithoutOwner();
        $this->transport->queueError(504, 'gateway_timeout');
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::labelCreatedAt(time(), 'ada.new@acme.test'));
        $this->transport->queueData(R::assignment('pkg-1'));

        signnet_CreateAccount($this->params(self::NEW_EMAIL));

        self::assertSame('success', signnet_CreateAccount($this->params(self::NEW_EMAIL)));
        self::assertSame([R::TENANT_ID, 'ada.new@acme.test'], [$this->link()->tenantId, $this->link()->ownerEmail]);
        self::assertCount(1, $this->requestsTo(R::ADD_USER_CALL));
    }

    #[Test]
    public function thePortalLeftOnAnEarlierAddressGetsItsOwnerToo(): void
    {
        $this->saveUnansweredAttempt('old.acme.test');
        $this->queuePortalWithoutOwner('old.acme.test');
        $this->transport->queueData(R::userAdded());

        $result = signnet_CreateAccount($this->params());

        self::assertStringStartsWith('The portal address was not changed to sign.acme.test.', $result);
        self::assertSame([R::TENANT_ID, 'old.acme.test'], [$this->link()->tenantId, $this->link()->hostname]);
        self::assertCount(1, $this->requestsTo(R::ADD_USER_CALL));
    }

    #[Test]
    public function linkingAPortalNobodyIsOnMakesTheClientItsOwner(): void
    {
        $this->queuePortalWithoutOwner();
        $this->transport->queueData(R::userAdded('restored'));

        self::assertSame('success', signnet_linkPortal($this->params(['domain' => 'sign.acme.test'])));

        self::assertTrue($this->bodySentTo(R::ADD_USER_CALL)['isAdmin']);
        self::assertSame([R::TENANT_ID, 'ada@acme.test'], [$this->link()->tenantId, $this->link()->ownerEmail]);
        self::assertSame([
            'Sign.net: the portal sign.acme.test had no owner, so the client was made its owner (ada@acme.test). '
                . 'Sign.net sent them no email: click "Resend owner invite" if they have no password yet.',
            'Sign.net: service #101 linked to the existing portal sign.acme.test, owned by ada@acme.test.',
        ], WhmcsFake::activityMessages());
    }

    #[Test]
    public function theServicePageShowsTheNewOwnerStraightAway(): void
    {
        $this->queuePortalWithoutOwner();
        $this->transport->queueData(R::userAdded());
        $this->transport->queueData(R::labelCreatedAt(time(), 'ada@acme.test'));

        signnet_linkPortal($this->params(['domain' => 'sign.acme.test']));

        self::assertStringContainsString('ada@acme.test', signnet_AdminServicesTabFields($this->params())['Owner']);
    }

    #[Test]
    public function aPortalWhoseUsersIncludeNoOwnerIsLinkedAsItIs(): void
    {
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::label(['owner' => null, 'memberCount' => 1]));

        self::assertSame('success', signnet_linkPortal($this->params(['domain' => 'sign.acme.test'])));
        self::assertSame([], $this->requestsTo(R::ADD_USER_CALL), 'Somebody else\'s people are on it.');
        self::assertSame('', $this->link()->ownerEmail);
    }

    #[Test]
    public function aPortalThatCannotGetItsOwnerIsNotLinked(): void
    {
        $this->queuePortalWithoutOwner();
        $this->transport->queueError(400, 'seat_quota_reached');

        self::assertStringContainsString(
            'Details: The portal has taken every seat its package allows. Give it more seats first, with an add-on or '
                . 'a larger package.',
            signnet_linkPortal($this->params(['domain' => 'sign.acme.test'])),
        );
        self::assertNull($this->links->find(self::SERVICE_ID));
        self::assertSame('', Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->value('username'));
    }

    #[Test]
    public function aClientWithNoLastNameIsAskedForOneFirst(): void
    {
        $this->queuePortalWithoutOwner();

        self::assertSame(
            'The client has no last name, which the portal owner needs.',
            signnet_linkPortal($this->params([
                'domain' => 'sign.acme.test',
                'clientsdetails' => ['lastname' => ''],
            ])),
        );
        self::assertSame([], $this->requestsTo(R::ADD_USER_CALL));
        self::assertNull($this->links->find(self::SERVICE_ID));
    }

    #[Test]
    public function resendingTheInviteSaysHowAPortalWithoutAnOwnerGetsOne(): void
    {
        $this->linkPortal();
        $this->transport->queueData(R::label(['owner' => null, 'memberCount' => 0]));

        self::assertSame(
            'The portal has no owner to invite. If the portal has no users at all, click "Unlink (keeps the '
            . 'portal)", then "Link existing portal", which makes the client its owner. Otherwise ask Sign.net to '
            . 'make one of its users an administrator.',
            signnet_resendOwnerInvite($this->params()),
        );
    }

    #[Test]
    public function theServicePageSaysHowAPortalWithoutAnOwnerGetsOne(): void
    {
        $this->linkPortal();
        $this->transport->queueData(R::label(['owner' => null, 'memberCount' => 0]));

        self::assertSame(
            'None. If the portal has no users at all, click &quot;Unlink (keeps the portal)&quot;, then &quot;Link '
            . 'existing portal&quot;, which makes the client its owner. Otherwise ask Sign.net to make one of its '
            . 'users an administrator.',
            signnet_AdminServicesTabFields($this->params())['Owner'],
        );
    }

    private function saveUnansweredAttempt(string $hostname = 'sign.acme.test'): void
    {
        $this->links->save(new ServiceLink(
            self::SERVICE_ID,
            $this->serverId,
            hostname: $hostname,
            ownerEmail: 'ada@acme.test',
            attemptState: ServiceLink::ATTEMPT_UNKNOWN,
            attemptAt: time() - 60,
        ));
    }

    private function queuePortalWithoutOwner(string $hostname = 'sign.acme.test'): void
    {
        $this->transport->queueData(R::labels([R::TENANT_ID => $hostname]));
        $this->transport->queueData(
            ['primaryHost' => $hostname, 'memberCount' => 0] + R::labelCreatedAt(time(), null),
        );
    }

    private function link(): ServiceLink
    {
        $link = $this->links->find(self::SERVICE_ID);
        self::assertNotNull($link);

        return $link;
    }
}
