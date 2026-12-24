<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\MeanwhileTransport;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;

/**
 * Two of WHMCS's requests on one service at the same time: neither undoes what the other saved.
 */
final class CommandsAtOnceTest extends ModuleTestCase
{
    private const ATTACH_CALL = 'POST ' . R::LABEL . '/domain/attach';
    private const REASON = 'Overdue on Payment';

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../modules/servers/signnet/signnet.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
        $this->queueToken();
    }

    /**
     * @return iterable<string, array{string, string}> The command's module function, and the call it waits for.
     */
    public static function commandsThatStoreWhatTheyLearnt(): iterable
    {
        yield 'Refresh from Sign.net' => ['signnet_refresh', 'GET ' . R::LABEL];
        yield 'Check again' => ['signnet_checkDomain', 'GET ' . R::LABEL];
        yield 'Retry domain attach' => ['signnet_retryDomainAttach', self::ATTACH_CALL];
    }

    /**
     * @param callable-string $command
     */
    #[Test]
    #[DataProvider('commandsThatStoreWhatTheyLearnt')]
    public function aSuspensionMadeWhileAnotherCommandWaitsIsStillWhmcss(string $command, string $call): void
    {
        $suspension = ['suspendedAt' => time() * 1000, 'suspendedBy' => 'Reseller', 'suspendReason' => self::REASON]
            + ApiFixtures::suspensionState();
        $this->queuePortal($call);
        $this->transport->queueData($suspension);
        $this->whileWaitingFor($call, function (): void {
            self::assertSame('success', signnet_SuspendAccount($this->params(['suspendreason' => self::REASON])));
        });

        self::assertSame('success', $command($this->params()));

        self::assertSame(ServiceLink::STATE_SUSPENDED, $this->link()->state);
        $this->transport->queueData(R::label(['status' => 'Suspended'] + $suspension));
        $this->transport->queueData(['status' => 'Active', 'suspendedAt' => null, 'suspendedBy' => null]
            + ApiFixtures::suspensionState());
        self::assertSame('success', signnet_UnsuspendAccount($this->params()), 'WHMCS lifts the suspension it made.');
    }

    #[Test]
    public function refreshRecordsASuspensionThoughAPageSavesTheDomainMeanwhile(): void
    {
        $portal = R::label(['status' => 'Suspended', 'suspendedAt' => 1_000, 'suspendedBy' => 'Reseller']);
        $this->transport->queueData($portal);
        $this->whileWaitingFor('GET ' . R::LABEL, function () use ($portal): void {
            (new ServiceRepository())->save($this->link()->with(['domainSetup' => $portal['domainSetup']]));
        });

        self::assertSame('success', signnet_refresh($this->params()));

        self::assertSame(ServiceLink::STATE_SUSPENDED, $this->link()->state);
    }

    /**
     * @param callable-string $command
     */
    #[Test]
    #[DataProvider('commandsThatStoreWhatTheyLearnt')]
    public function aPortalDeletedWhileAnotherCommandWaitsStaysDeleted(string $command, string $call): void
    {
        $this->queuePortal($call);
        $this->transport->queueData(['status' => 'deprovisioned']);
        $this->whileWaitingFor($call, function (): void {
            $always = $this->params(['configoption3' => 'always']);
            self::assertSame('success', signnet_TerminateAccount($always));
        });

        $command($this->params());

        self::assertSame(ServiceLink::STATE_TERMINATED, $this->link()->state);
    }

    /**
     * Sign.net's answer to $call: the portal of an active service, or its domain setup alone.
     */
    private function queuePortal(string $call): void
    {
        $portal = R::labelCreatedAt(time());
        $this->transport->queueData($call === self::ATTACH_CALL ? ['domainSetup' => $portal['domainSetup']] : $portal);
    }

    private function whileWaitingFor(string $call, \Closure $work): void
    {
        ClientFactory::useTestDoubles(new MeanwhileTransport($this->transport, $call, $work), $this->sleeper);
    }

    private function link(): ServiceLink
    {
        $link = (new ServiceRepository())->find(self::SERVICE_ID);
        self::assertNotNull($link);

        return $link;
    }
}
