<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Provisioning\PortalDeletion;
use WHMCS\Database\Capsule;

/**
 * "Allow deletion", the service page's button that lets one Terminate delete a portal its product protects.
 */
final class AllowDeletionTest extends ModuleTestCase
{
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
        $this->linkPortal();
    }

    #[Test]
    public function itDeletesNothingItselfAndLetsTheNextTerminateDelete(): void
    {
        $refused = signnet_TerminateAccount($this->params());
        $allowed = signnet_allowDeletion($this->params());
        $callsBefore = $this->calls();
        $activity = WhmcsFake::activityMessages();
        $this->queueToken();
        $this->transport->queueData(['status' => 'deprovisioned']);
        $deleted = signnet_TerminateAccount($this->params());

        self::assertStringStartsWith('Not deleted: ', $refused);
        self::assertSame(['success', []], [$allowed, $callsBefore]);
        self::assertSame(['Sign.net: deletion of the portal sign.acme.test (tenant ' . R::TENANT_ID . ') was allowed '
            . 'for service #101. A Terminate run within an hour deletes it.'], $activity);
        self::assertSame('success', $deleted);
        self::assertSame([...self::FIRST_CALLS, 'DELETE ' . R::LABEL], $this->calls());
    }

    #[Test]
    public function itWorksWithoutAUsableServer(): void
    {
        self::assertSame('success', signnet_allowDeletion($this->params(['serverpassword' => ''])));
    }

    #[Test]
    public function theServicePageSaysHowLongDeletionIsAllowed(): void
    {
        signnet_TerminateAccount($this->params());
        $this->changeLink(['deletionAllowedAt' => time() - 1200]);
        $this->queueToken();
        $this->transport->queueData(R::labelCreatedAt(time()));
        $allowed = signnet_AdminServicesTabFields($this->params());
        $this->changeLink(['deletionAllowedAt' => time() - 3600]);
        $expired = signnet_AdminServicesTabFields($this->params());

        self::assertSame(
            '<span class="text-danger">Deletion is allowed for another 40 min. Run Terminate to delete the '
                . 'portal.</span>',
            $allowed['Needs attention'],
        );
        self::assertStringContainsString('Not deleted: ', $expired['Needs attention']);
    }

    #[Test]
    public function anotherFailureIsStillShownWhileDeletionIsAllowed(): void
    {
        $this->changeLink(['deletionAllowedAt' => time(), 'lastError' => 'The package PRO is archived.']);
        $this->queueToken();
        $this->transport->queueData(R::labelCreatedAt(time()));

        $attention = signnet_AdminServicesTabFields($this->params())['Needs attention'];

        self::assertStringContainsString('Deletion is allowed for another 60 min.', $attention);
        self::assertStringContainsString('The package PRO is archived.', $attention);
    }

    #[Test]
    public function thePageOfAnEndedServiceSaysWhyItsPortalWasNotDeleted(): void
    {
        Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->update(['domainstatus' => 'Cancelled']);
        signnet_TerminateAccount($this->params());
        $this->queueToken();
        $this->transport->queueData(R::labelCreatedAt(time()));

        $attention = signnet_AdminServicesTabFields($this->params())['Needs attention'];

        self::assertStringContainsString('Not deleted: ', $attention);
        self::assertStringContainsString('Cancelled, but the portal still exists.', $attention);
    }

    /**
     * @param array<string, mixed> $portal
     */
    #[Test]
    #[DataProvider('servicesWithoutALivePortal')]
    public function aServiceWithoutALivePortalHasNothingToDelete(array $portal, string $answer): void
    {
        $this->changeLink($portal);

        self::assertSame($answer, signnet_allowDeletion($this->params()));

        self::assertNull($this->links->find(self::SERVICE_ID)?->deletionAllowedAt);
        self::assertSame([], WhmcsFake::activityMessages());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function servicesWithoutALivePortal(): iterable
    {
        yield 'no portal' => [['tenantId' => null], 'This service has no Sign.net portal.'];
        yield 'a deleted portal' => [['state' => ServiceLink::STATE_TERMINATED], PortalDeletion::MESSAGE];
    }

    #[Test]
    public function thePermissionIsForThatPortalAlone(): void
    {
        signnet_allowDeletion($this->params());
        $allowed = $this->links->find(self::SERVICE_ID);
        signnet_unlinkPortal($this->params());

        self::assertNotNull($allowed?->deletionAllowedAt);
        self::assertNull($this->links->find(self::SERVICE_ID)?->deletionAllowedAt, 'Another may be linked next.');
        self::assertNull($allowed->withDeletedPortal()->deletionAllowedAt);
        self::assertNull($allowed->forNewPortal()->deletionAllowedAt);
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function changeLink(array $changes): void
    {
        $link = $this->links->find(self::SERVICE_ID);
        self::assertNotNull($link);
        $this->links->save($link->with($changes));
    }
}
