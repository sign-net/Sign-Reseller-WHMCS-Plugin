<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Whmcs\Admin\EmailTemplateInstaller;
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

    private function link(): ServiceLink
    {
        $link = $this->links->find(self::SERVICE_ID);
        self::assertNotNull($link);

        return $link;
    }
}
