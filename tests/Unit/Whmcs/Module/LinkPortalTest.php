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
use SignNet\Whmcs\Admin\EmailTemplateInstaller;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Db\Rows;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Hooks\WelcomeEmailFields;
use WHMCS\Database\Capsule;

/**
 * "Link existing portal": which portal it finds, and what the service then holds of it.
 */
final class LinkPortalTest extends ModuleTestCase
{
    private const OTHER_TENANT = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    private const DNS_PENDING = [
        'attached' => true,
        'verified' => false,
        'records' => [['type' => 'CNAME', 'name' => 'sign.acme.test', 'value' => 'first.example.net']],
        'note' => null,
    ];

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
    public function aServiceThatManagesAPortalIsUnlinkedFromItFirst(): void
    {
        $this->linkPortal();

        self::assertSame(
            'This service already manages a portal. Unlink it first.',
            signnet_linkPortal($this->params(['username' => self::OTHER_TENANT])),
        );
        self::assertSame([], $this->calls());
        self::assertSame(R::TENANT_ID, $this->links->find(self::SERVICE_ID)?->tenantId);
    }

    #[Test]
    public function thePagesAndTheEmailShowThePortalsOwnNameOwnerAndDns(): void
    {
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::label(['domainSetup' => self::DNS_PENDING]));

        self::assertSame('success', signnet_linkPortal($this->params(['username' => R::TENANT_ID])));

        self::assertSame([
            'signnet_portal_url' => 'https://sign.acme.test',
            'signnet_portal_name' => 'Acme Sign',
            'signnet_portal_host' => 'sign.acme.test',
            'signnet_owner_email' => 'owner@acme.test',
            'signnet_dns_records' => 'CNAME sign.acme.test first.example.net',
            'signnet_domain_ready' => 'no',
        ], (new WelcomeEmailFields())->mergeFields([
            'messagename' => EmailTemplateInstaller::NAME,
            'relid' => self::SERVICE_ID,
        ]));

        $this->transport->queueData(R::label(['domainSetup' => self::DNS_PENDING]));
        $view = signnet_ClientArea($this->params())['templateVariables']['signnet'];
        self::assertSame('Acme Sign', $view['portalName']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function waysToWriteAnAddress(): iterable
    {
        yield 'the address' => ['xn--bcher-kva.acme.test'];
        yield 'as a browser shows it' => ['https://xn--bcher-kva.acme.test/login'];
        yield 'with a port and a dot at the end' => ['XN--bcher-kva.acme.test.:443'];
        yield 'in its own letters' => ['Bücher.acme.test'];
        yield 'the custom domain' => ['portal.other.test'];
        yield 'the custom domain as a browser shows it' => ['https://Portal.other.test/'];
    }

    #[Test]
    #[DataProvider('waysToWriteAnAddress')]
    public function thePortalIsFoundByItsAddressHoweverThatIsWritten(string $domain): void
    {
        $labels = R::labels([
            self::OTHER_TENANT => 'another.acme.test',
            R::TENANT_ID => 'xn--bcher-kva.acme.test',
        ]);
        $labels['privateLabels'][1]['customDomain'] = 'portal.other.test';
        $this->transport->queueData($labels);
        $this->transport->queueData(R::label());

        self::assertSame('success', signnet_linkPortal($this->params(['domain' => $domain])));
        self::assertSame(
            [R::TENANT_ID, 'xn--bcher-kva.acme.test'],
            [$this->link()->tenantId, $this->link()->hostname],
        );
        self::assertSame(
            'xn--bcher-kva.acme.test',
            Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->value('domain'),
            'The service then holds the portal\'s own address.',
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function domainsThatNameNoPortal(): iterable
    {
        yield 'none' => [''];
        yield 'not an address' => ['acme'];
        yield 'another address' => ['other.acme.test'];
    }

    #[Test]
    #[DataProvider('domainsThatNameNoPortal')]
    public function noPortalIsLinkedForADomainThatNamesNone(string $domain): void
    {
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));

        self::assertSame(
            'No portal of yours matches the tenant id in Username or the hostname in Domain.',
            signnet_linkPortal($this->params(['domain' => $domain])),
        );
        self::assertNull($this->links->find(self::SERVICE_ID));
    }

    #[Test]
    public function aTenantIdInUsernameCountsBeforeTheDomain(): void
    {
        $this->transport->queueData(R::labels([
            R::TENANT_ID => 'sign.acme.test',
            self::OTHER_TENANT => 'other.acme.test',
        ]));
        $this->transport->queueData(R::label());

        self::assertSame('success', signnet_linkPortal($this->params([
            'username' => self::OTHER_TENANT,
            'domain' => 'sign.acme.test',
        ])));
        self::assertSame(
            [self::OTHER_TENANT, 'other.acme.test'],
            [$this->link()->tenantId, $this->link()->hostname],
        );
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function fieldsTypedOnceUnlinked(): iterable
    {
        yield 'nothing' => [[], R::TENANT_ID];
        yield 'nothing, with a Username WHMCS made up' => [['username' => 'signacme'], R::TENANT_ID];
        yield 'nothing, with the tenant id version 1.1.0 left' => [['username' => R::TENANT_ID], R::TENANT_ID];
        yield 'the address of another portal' => [['domain' => 'other.acme.test'], self::OTHER_TENANT];
        yield 'the tenant id of another portal' => [['username' => self::OTHER_TENANT], self::OTHER_TENANT];
        yield 'that tenant id in capitals, between spaces' => [
            ['username' => ' ' . strtoupper(self::OTHER_TENANT) . ' '],
            self::OTHER_TENANT,
        ];
    }

    /**
     * @param array<string, string> $typed
     */
    #[Test]
    #[DataProvider('fieldsTypedOnceUnlinked')]
    public function onceUnlinkedTheServiceTakesThePortalItsFieldsName(array $typed, string $tenantId): void
    {
        $labels = R::labels([R::TENANT_ID => 'sign.acme.test', self::OTHER_TENANT => 'other.acme.test']);
        $this->transport->queueData($labels);
        $this->transport->queueData(R::label());
        $this->transport->queueData($labels);
        $this->transport->queueData(R::label());

        self::assertSame('success', signnet_linkPortal($this->saved(['domain' => 'sign.acme.test'])));
        self::assertSame('success', signnet_unlinkPortal($this->saved()));
        self::assertSame('success', signnet_linkPortal($this->saved($typed)));

        self::assertSame($tenantId, $this->link()->tenantId);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function fieldsThatDisagreeOnceUnlinked(): iterable
    {
        yield 'a tenant id no portal has' => [['username' => str_repeat('c', 32)]];
        yield 'another address, with the tenant id version 1.1.0 left' => [
            ['username' => R::TENANT_ID, 'domain' => 'other.acme.test'],
        ];
        yield 'an address no portal has, with that tenant id' => [
            ['username' => R::TENANT_ID, 'domain' => 'wrong.acme.test'],
        ];
        yield 'no address, with that tenant id' => [['username' => R::TENANT_ID, 'domain' => 'other']];
    }

    /**
     * @param array<string, string> $typed
     */
    #[Test]
    #[DataProvider('fieldsThatDisagreeOnceUnlinked')]
    public function anUnlinkedServiceDoesNotGetItsEarlierPortalBackWhenAFieldNamesAnother(array $typed): void
    {
        $this->links->save(new ServiceLink(
            self::SERVICE_ID,
            $this->serverId,
            hostname: 'sign.acme.test',
            state: ServiceLink::STATE_UNLINKED,
        ));
        $this->transport->queueData(R::labels([
            R::TENANT_ID => 'sign.acme.test',
            self::OTHER_TENANT => 'other.acme.test',
        ]));

        self::assertSame(
            'Username and Domain do not name the same portal. Correct or empty the wrong one, save, and try again.',
            signnet_linkPortal($this->params($typed + ['domain' => 'sign.acme.test'])),
        );
        self::assertFalse($this->link()->isLinked());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function addressesOfAPortalMadeSince(): iterable
    {
        yield 'another address' => ['other.acme.test'];
        yield 'the deleted portal\'s address' => ['sign.acme.test'];
    }

    #[Test]
    #[DataProvider('addressesOfAPortalMadeSince')]
    public function theTenantIdOfADeletedPortalDoesNotHideTheOneInDomain(string $address): void
    {
        $this->linkPortal(ServiceLink::STATE_TERMINATED);
        $this->transport->queueData(R::labels([self::OTHER_TENANT => $address]));
        $this->transport->queueData(R::label());

        self::assertSame('success', signnet_linkPortal($this->saved(['domain' => $address])));
        self::assertSame(
            [self::OTHER_TENANT, $address],
            [$this->link()->tenantId, $this->link()->hostname],
        );
    }

    #[Test]
    public function nothingIsLeftOfThePortalTheServiceNamedBefore(): void
    {
        $this->links->save(new ServiceLink(
            self::SERVICE_ID,
            $this->serverId + 1,
            hostname: 'sign.other.test',
            portalName: 'Other Sign',
            ownerEmail: 'owner@other.test',
            state: ServiceLink::STATE_UNLINKED,
            domainSetup: ['attached' => true, 'verified' => true, 'records' => [], 'note' => null],
        ));
        $nameless = R::labels([R::TENANT_ID => 'sign.acme.test']);
        unset($nameless['privateLabels'][0]['appName']);
        $this->transport->queueData($nameless);
        $this->transport->queueData(R::label(['owner' => null, 'domainSetup' => self::DNS_PENDING]));

        self::assertSame('success', signnet_linkPortal($this->params(['username' => R::TENANT_ID])));

        $link = $this->link();
        self::assertSame(
            [$this->serverId, 'sign.acme.test', '', '', self::DNS_PENDING],
            [$link->serverId, $link->hostname, $link->portalName, $link->ownerEmail, $link->domainSetup],
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>}> What Create left in the service's link.
     */
    public static function ordersThatWait(): iterable
    {
        yield 'held over the allowance' => [[
            'packageState' => ServiceLink::PACKAGE_HELD,
            'heldWarnings' => ['documents: 110 needed, 10 left (100 over)'],
            'heldExcess' => ['documents' => 100],
            'approvedAt' => 1_000,
            'lastError' => 'Held: this goes past your Sign.net allowance.',
        ]];
        yield 'refused' => [['attemptState' => ServiceLink::ATTEMPT_FAILED, 'lastError' => 'Already in use.']];
        yield 'without an answer' => [['attemptState' => ServiceLink::ATTEMPT_UNKNOWN, 'attemptAt' => 1_000]];
    }

    /**
     * @param array<string, mixed> $left
     */
    #[Test]
    #[DataProvider('ordersThatWait')]
    public function anOrderNoLongerWaitsOnceItsServiceIsLinkedToAPortal(array $left): void
    {
        $fresh = new ServiceLink(self::SERVICE_ID, $this->serverId, hostname: 'sign.acme.test');
        $waiting = $fresh->with($left);
        $this->links->save($waiting);
        self::assertCount(1, (new AttentionList())->build([], []), 'The order waits.');
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::label());

        self::assertSame('success', signnet_linkPortal($this->params(['domain' => 'sign.acme.test'])));

        $link = $this->link();
        self::assertSame([], (new AttentionList())->build([], []));
        $columnsLeft = array_diff_assoc($waiting->toRow(), $fresh->toRow());
        self::assertSame([], array_intersect_assoc($columnsLeft, $link->toRow()), 'Nothing of it is kept.');
        self::assertSame(self::ORDER_ID, $link->orderId, 'The link is still that of the same WHMCS order.');
    }

    #[Test]
    public function theServiceThePortalIsTakenFromNoLongerNamesIt(): void
    {
        $this->endedServiceWithThePortal();

        self::assertSame('success', signnet_linkPortal($this->params(['username' => R::TENANT_ID])));

        self::assertSame(['', R::TENANT_ID], [$this->username(202), $this->username(self::SERVICE_ID)]);
        self::assertStringEndsWith(' Service #202 no longer has it.', WhmcsFake::activityMessages()[0] ?? '');
    }

    #[Test]
    public function aServiceThatVersionOneUnlinkedFromThePortalNoLongerNamesIt(): void
    {
        foreach ([202 => R::TENANT_ID, 203 => 'acme'] as $serviceId => $username) {
            $this->insertService($serviceId, 'Active');
            Capsule::table('tblhosting')->where('id', $serviceId)->update(['username' => $username]);
        }
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::label());

        self::assertSame('success', signnet_linkPortal($this->params(['username' => R::TENANT_ID])));

        self::assertSame(['', 'acme'], [$this->username(202), $this->username(203)]);
        self::assertStringNotContainsString('no longer has it', WhmcsFake::activityMessages()[0] ?? '');
    }

    #[Test]
    public function aPortalItsServiceGotBackMeanwhileStaysThere(): void
    {
        $former = $this->endedServiceWithThePortal();
        $this->whileWaitingForThePortal(function () use ($former): void {
            Capsule::table('tblhosting')->where('id', 202)->update(['domainstatus' => 'Active']);
            $this->links->save($former->with(['state' => ServiceLink::STATE_ACTIVE]));
        });

        self::assertSame(
            'That portal is linked to service #202.',
            signnet_linkPortal($this->params(['username' => R::TENANT_ID])),
        );

        self::assertSame(202, $this->links->findByTenant(R::TENANT_ID)?->serviceId);
        self::assertNull($this->links->find(self::SERVICE_ID));
        self::assertSame([R::TENANT_ID, ''], [$this->username(202), $this->username(self::SERVICE_ID)]);
    }

    #[Test]
    public function aPortalThatItsFormerServiceWasGivenMeanwhileIsKept(): void
    {
        $former = $this->endedServiceWithThePortal();
        $this->whileWaitingForThePortal(function () use ($former): void {
            $this->links->save($former->with([
                'tenantId' => self::OTHER_TENANT,
                'hostname' => 'sign.other.test',
                'state' => ServiceLink::STATE_ACTIVE,
            ]));
        });

        self::assertSame('success', signnet_linkPortal($this->params(['username' => R::TENANT_ID])));

        self::assertSame(self::SERVICE_ID, $this->links->findByTenant(R::TENANT_ID)?->serviceId);
        self::assertSame(202, $this->links->findByTenant(self::OTHER_TENANT)?->serviceId);
    }

    #[Test]
    public function itTriesAgainWhenMysqlEndsItForAnotherRequest(): void
    {
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::label());
        $isFirstTry = true;
        Capsule::connection()->beforeExecuting(static function (string $query) use (&$isFirstTry): void {
            if ($isFirstTry && str_contains($query, Schema::USAGE)) {
                $isFirstTry = false;
                throw new \PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to '
                    . 'get lock; try restarting transaction');
            }
        });

        self::assertSame('success', signnet_linkPortal($this->params(['username' => R::TENANT_ID])));

        self::assertSame([false, R::TENANT_ID], [$isFirstTry, $this->link()->tenantId]);
    }

    #[Test]
    public function itClaimsThePortalBeforeItChangesWhmcsServices(): void
    {
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::label());
        $changed = [];
        Capsule::connection()->beforeExecuting(static function (string $query, array $values) use (&$changed): void {
            if (preg_match('/^(?:insert into|update) ["`](\w+)/', $query, $table) === 1) {
                $changed[] = in_array(R::TENANT_ID, $values, true) ? $table[1] : '';
            }
        });

        self::assertSame('success', signnet_linkPortal($this->params(['username' => R::TENANT_ID])));

        self::assertSame([Schema::SERVICES, 'tblhosting'], array_values(array_unique(array_filter(
            $changed,
            static fn (string $table): bool => $table !== '',
        ))), 'MySQL would end one of two simultaneous requests twice.');
    }

    /**
     * Service 202, which WHMCS has ended, with the portal: the plugin recorded it as deleted, and Sign.net has it.
     */
    private function endedServiceWithThePortal(): ServiceLink
    {
        $this->insertService(202, 'Cancelled');
        Capsule::table('tblhosting')->where('id', 202)->update(['username' => R::TENANT_ID]);
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::label());

        return $this->links->save(new ServiceLink(
            202,
            $this->serverId,
            R::TENANT_ID,
            'sign.acme.test',
            state: ServiceLink::STATE_TERMINATED,
        ));
    }

    /** Lets another request do $work while Sign.net is asked for the portal. */
    private function whileWaitingForThePortal(\Closure $work): void
    {
        ClientFactory::useTestDoubles(
            new MeanwhileTransport($this->transport, 'GET ' . R::LABEL, $work),
            $this->sleeper,
        );
    }

    private function username(int $serviceId): string
    {
        return (string) Capsule::table('tblhosting')->where('id', $serviceId)->value('username');
    }

    /**
     * The module parameters of the service once an administrator has typed $typed into its fields and saved.
     *
     * @param array<string, string> $typed By column of tblhosting.
     *
     * @return array<string, mixed>
     */
    private function saved(array $typed = []): array
    {
        $service = Capsule::table('tblhosting')->where('id', self::SERVICE_ID);
        if ($typed !== []) {
            (clone $service)->update($typed);
        }

        return $this->params(Rows::first((clone $service)->select('username', 'domain')) ?? []);
    }

    private function link(): ServiceLink
    {
        $link = $this->links->find(self::SERVICE_ID);
        self::assertNotNull($link);

        return $link;
    }
}
