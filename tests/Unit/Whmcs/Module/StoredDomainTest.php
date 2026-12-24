<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\MeanwhileTransport;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Whmcs\Admin\Dashboard\AttentionList;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use WHMCS\Database\Capsule;

/**
 * What a service's link keeps of its portal's domain setup, whoever reads the portal.
 */
final class StoredDomainTest extends ModuleTestCase
{
    private const NOT_ATTACHED = ['attached' => false, 'verified' => false, 'records' => [], 'note' => 'Not yet.'];
    private const ATTACHED = ['attached' => true, 'verified' => false, 'records' => [], 'note' => null];
    private const LIVE = ['attached' => true, 'verified' => true, 'records' => [], 'note' => null];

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
        $this->links->save($this->link()->with(['domainSetup' => self::NOT_ATTACHED, 'portalName' => 'Kept']));
        $this->queueToken();
    }

    /**
     * @return iterable<string, array{callable-string}>
     */
    public static function pages(): iterable
    {
        yield 'the service page' => ['signnet_AdminServicesTabFields'];
        yield 'the client area' => ['signnet_ClientArea'];
    }

    /**
     * @param callable-string $page
     */
    #[Test]
    #[DataProvider('pages')]
    public function theDashboardStopsSayingAnAddressIsNotAttachedOnceAPageReadsThatItIs(string $page): void
    {
        self::assertCount(1, (new AttentionList())->build([], []), 'The address is not attached yet.');
        $this->transport->queueData(R::label(['domainSetup' => self::ATTACHED]));

        $page($this->params());

        self::assertSame(self::ATTACHED, $this->link()->domainSetup);
        self::assertSame([], (new AttentionList())->build([], []));
        self::assertSame('Kept', $this->link()->portalName, 'Only the domain is saved.');
    }

    /**
     * @param callable-string $page
     */
    #[Test]
    #[DataProvider('pages')]
    public function anAddressThatWasLiveIsNotTakenBackByAnAnswerThatDoesNotConfirmIt(string $page): void
    {
        $this->links->save($this->link()->with(['domainSetup' => self::LIVE]));
        $this->transport->queueData(R::label(['domainSetup' => self::NOT_ATTACHED]));

        $page($this->params());

        self::assertSame(self::LIVE, $this->link()->domainSetup);
        self::assertSame([], (new AttentionList())->build([], []), 'It is not listed as not attached.');
    }

    #[Test]
    public function aPageThatReadsNothingNewSavesNothing(): void
    {
        $this->transport->queueData(R::label(['domainSetup' => self::NOT_ATTACHED]));
        $saves = 0;
        self::onEverySave(static function () use (&$saves): void {
            $saves++;
        });

        signnet_AdminServicesTabFields($this->params());

        self::assertSame(0, $saves);
    }

    /**
     * @param callable-string $page
     */
    #[Test]
    #[DataProvider('pages')]
    public function aPageUndoesNothingThatACommandSavedWhileItWaitedForSignNet(string $page): void
    {
        $this->transport->queueData(R::label(['domainSetup' => self::ATTACHED]));
        $suspend = fn () => $this->links->save($this->link()->withWhmcsSuspension(1_000));
        ClientFactory::useTestDoubles(
            new MeanwhileTransport($this->transport, 'GET ' . R::LABEL, $suspend),
            $this->sleeper,
        );

        $page($this->params());

        $link = $this->link();
        self::assertSame(
            [self::ATTACHED, ServiceLink::STATE_SUSPENDED, 1_000],
            [$link->domainSetup, $link->state, $link->whmcsSuspendedAt],
        );
    }

    #[Test]
    public function aPageIsShownThoughWhatItReadCannotBeSaved(): void
    {
        $this->transport->queueData(R::label(['domainSetup' => self::ATTACHED]));
        self::onEverySave(static fn () => throw new \RuntimeException('The table is locked.'));

        $domain = signnet_AdminServicesTabFields($this->params())['Domain'];

        self::assertStringContainsString('DNS pending', $domain);
        self::assertSame(self::NOT_ATTACHED, $this->link()->domainSetup);
        self::assertStringContainsString('RuntimeException: The table is locked.', WhmcsFake::moduleLogText());
    }

    /**
     * @return iterable<string, array{callable-string, array<string, mixed>}> A command, and Sign.net's answer to it.
     */
    public static function commandsThatAskAgain(): iterable
    {
        yield 'Refresh from Sign.net' => ['signnet_refresh', R::label(['domainSetup' => self::LIVE])];
        yield 'Check again' => ['signnet_checkDomain', R::label(['domainSetup' => self::LIVE])];
        yield 'Retry domain attach' => ['signnet_retryDomainAttach', ['domainSetup' => self::LIVE]];
    }

    /**
     * @param callable-string $command
     * @param array<string, mixed> $answer
     */
    #[Test]
    #[DataProvider('commandsThatAskAgain')]
    public function aCommandSavesWhatItLearnsOfTheDomain(string $command, array $answer): void
    {
        $this->usageWasJustRead();
        $this->transport->queueData($answer);

        self::assertSame('success', $command($this->params()));

        self::assertSame(self::LIVE, $this->link()->domainSetup);
    }

    /**
     * Runs $work before each statement that changes a link.
     */
    private static function onEverySave(\Closure $work): void
    {
        Capsule::connection()->beforeExecuting(static function (string $query) use ($work): void {
            if (str_starts_with($query, 'update') && str_contains($query, Schema::SERVICES)) {
                $work();
            }
        });
    }

    private function link(): ServiceLink
    {
        $link = $this->links->find(self::SERVICE_ID);
        self::assertNotNull($link);

        return $link;
    }
}
