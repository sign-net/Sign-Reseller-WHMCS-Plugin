<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Whmcs\Admin\EmailTemplateInstaller;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Hooks\WelcomeEmailFields;

/**
 * "Link existing portal": which portal it finds, and what the service then holds of it.
 */
final class LinkPortalTest extends ModuleTestCase
{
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
