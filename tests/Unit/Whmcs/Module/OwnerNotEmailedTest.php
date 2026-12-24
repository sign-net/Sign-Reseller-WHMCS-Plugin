<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\MeanwhileTransport;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use WHMCS\Database\Capsule;

/**
 * A portal Sign.net made whose owner it could not send the set-password email: the portal is ready, so Create
 * succeeds, but nobody can sign in until an administrator has the email sent again.
 */
final class OwnerNotEmailedTest extends ModuleTestCase
{
    private const INVITE_CALL = 'POST ' . R::LABEL . '/users/u-owner/invite';
    private const NEEDS_THE_EMAIL = 'The portal was created, but Sign.net could not send its owner the set-password '
        . 'email. Click &quot;Resend owner invite&quot;.';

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
        $this->queueToken();
    }

    #[Test]
    public function createSucceedsAndSaysTheOwnerWasNotEmailed(): void
    {
        self::assertSame('success', $this->create(isOwnerEmailed: false));

        self::assertContains(
            'Sign.net: portal sign.acme.test created for service #101, but Sign.net could not send its owner the '
                . 'set-password email. In a few minutes, click "Resend owner invite" on the service.',
            WhmcsFake::activityMessages(),
        );
        self::assertStringContainsString(self::NEEDS_THE_EMAIL, $this->needsAttention());
    }

    #[Test]
    public function anOwnerWhoWasEmailedNeedsNothing(): void
    {
        $this->create(isOwnerEmailed: true);

        self::assertNull($this->link()->ownerNotEmailedAt);
        self::assertStringNotContainsString('Resend owner invite', $this->needsAttention());
    }

    #[Test]
    public function resendingTheInviteEndsIt(): void
    {
        $this->createPortalWhoseOwnerWasNotEmailed();
        $this->transport->queueData(R::label());
        $this->transport->queueData(['status' => 'sent']);

        self::assertSame('success', signnet_resendOwnerInvite($this->params()));

        self::assertCount(1, $this->requestsTo(self::INVITE_CALL));
        self::assertNull($this->link()->ownerNotEmailedAt);
        self::assertStringNotContainsString('Resend owner invite', $this->needsAttention());
    }

    #[Test]
    public function aRefusedResendLeavesIt(): void
    {
        $this->createPortalWhoseOwnerWasNotEmailed();
        $this->transport->queueData(R::label());
        $this->transport->queueError(429, 'too_frequent', ['Retry-After' => '200']);

        self::assertNotSame('success', signnet_resendOwnerInvite($this->params()));

        self::assertCount(1, $this->requestsTo(self::INVITE_CALL));
        self::assertNotNull($this->link()->ownerNotEmailedAt);
        self::assertStringContainsString(self::NEEDS_THE_EMAIL, $this->needsAttention());
    }

    /**
     * @param array<string, mixed> $answer Sign.net's to that command.
     * @param callable(array<string, mixed>): string $command
     */
    #[Test]
    #[DataProvider('commandsThatMayRunMeanwhile')]
    public function resendingTheInviteUndoesNothingDoneMeanwhile(array $answer, callable $command, string $state): void
    {
        $this->createPortalWhoseOwnerWasNotEmailed();
        $this->transport->queueData(R::label());
        $this->transport->queueData(['status' => 'sent']);
        $this->transport->queueData($answer);
        $meanwhile = function () use ($command): void {
            self::assertSame('success', $command($this->params(['configoption3' => 'always'])));
        };
        $transport = new MeanwhileTransport($this->transport, self::INVITE_CALL, $meanwhile);
        ClientFactory::useTestDoubles($transport, $this->sleeper);

        self::assertSame('success', signnet_resendOwnerInvite($this->params()));

        self::assertSame([$state, null], [$this->link()->state, $this->link()->ownerNotEmailedAt]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, callable, string}> With the state it leaves the portal in.
     */
    public static function commandsThatMayRunMeanwhile(): iterable
    {
        yield 'Suspend' => [
            ApiFixtures::suspensionState(),
            static fn (array $params): string => signnet_SuspendAccount($params),
            ServiceLink::STATE_SUSPENDED,
        ];
        yield 'Terminate' => [
            ['status' => 'deprovisioned'],
            static fn (array $params): string => signnet_TerminateAccount($params),
            ServiceLink::STATE_TERMINATED,
        ];
    }

    #[Test]
    public function nobodyIsToBeEmailedOnceWhmcsHasEndedTheService(): void
    {
        $this->createPortalWhoseOwnerWasNotEmailed();
        Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->update(['domainstatus' => 'Cancelled']);

        self::assertStringNotContainsString('Resend owner invite', $this->needsAttention());
    }

    /**
     * @param callable(array<string, mixed>): string $command
     */
    #[Test]
    #[DataProvider('commandsThatEndThePortalsPlaceInWhmcs')]
    public function itEndsWithThePortal(callable $command): void
    {
        $this->createPortalWhoseOwnerWasNotEmailed();
        $this->transport->queueData(['status' => 'deprovisioned']);

        self::assertSame('success', $command($this->params(['configoption3' => 'always'])));

        self::assertNull($this->link()->ownerNotEmailedAt);
    }

    /**
     * @return iterable<string, array{callable}>
     */
    public static function commandsThatEndThePortalsPlaceInWhmcs(): iterable
    {
        yield 'Terminate' => [static fn (array $params): string => signnet_TerminateAccount($params)];
        yield 'Unlink' => [static fn (array $params): string => signnet_unlinkPortal($params)];
    }

    private function createPortalWhoseOwnerWasNotEmailed(): void
    {
        $this->create(isOwnerEmailed: false);
        self::assertNotNull($this->link()->ownerNotEmailedAt);
    }

    private function create(bool $isOwnerEmailed): string
    {
        $this->transport->queueData(R::quota());
        $this->transport->queueData(R::package());
        $this->transport->queueData(['ownerEmailed' => $isOwnerEmailed] + R::provisioned(R::assigned()));

        return signnet_CreateAccount($this->params());
    }

    /** The service page's "Needs attention", empty when nothing does. */
    private function needsAttention(): string
    {
        $this->transport->queueData(R::label(['status' => 'Active']));

        return signnet_AdminServicesTabFields($this->params())['Needs attention'] ?? '';
    }

    private function link(): ServiceLink
    {
        $link = $this->links->find(self::SERVICE_ID);
        self::assertNotNull($link);

        return $link;
    }
}
