<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Import;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Model\PrivateLabelSummary;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Tests\Support\WhmcsCatalogueSchema;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Import\PortalImport;
use SignNet\Whmcs\Import\PortalServices;
use SignNet\Whmcs\Import\ServiceInTheWay;
use WHMCS\Database\Capsule;

/**
 * Which services keep a portal from being imported, and what the administrator is told to do about each.
 */
final class PortalServicesTest extends DatabaseTestCase
{
    private const TENANT = '0f1e2d3c4b5a69788796a5b4c3d2e1f0';
    private const HOST = 'sign.acme.test';
    private const CUSTOM_DOMAIN = 'docs.acme.test';

    private int $portalProduct;

    protected function setUp(): void
    {
        parent::setUp();
        WhmcsCatalogueSchema::create();
        Capsule::table('tblclients')->insert(['id' => 7, 'companyname' => 'Acme &amp; Co']);
        $this->portalProduct = WhmcsCatalogueSchema::insertProduct('Team portal', 'signnet');
    }

    #[Test]
    public function aPortalNoServiceKnowsCanBeImported(): void
    {
        $this->insertService(domain: 'other.acme.test');

        self::assertNull($this->inTheWay());
    }

    #[Test]
    public function aPortalAServiceManagesHasNothingToImport(): void
    {
        $serviceId = $this->insertService();
        $this->link($serviceId, self::TENANT);

        $inTheWay = $this->inTheWay();

        self::assertSame([$serviceId, 7, true], [$inTheWay?->serviceId, $inTheWay?->clientId, $inTheWay?->isManager]);
        self::assertSame(sprintf('Service #%d manages this portal.', $serviceId), $inTheWay?->why);
    }

    #[Test]
    public function aPortalWhoseServiceWasDeletedCanBeImported(): void
    {
        $serviceId = $this->insertService();
        $this->link($serviceId, self::TENANT);
        Capsule::table('tblhosting')->delete($serviceId);

        self::assertNull($this->inTheWay());
    }

    #[Test]
    public function aServiceGivenTheIdOfTheDeletedOneIsUnlinkedFirst(): void
    {
        $serviceId = $this->insertService();
        $this->link($serviceId, self::TENANT);
        Capsule::table('tblhosting')->where('id', $serviceId)->update(['orderid' => 900, 'domain' => 'new.test']);

        $inTheWay = $this->inTheWay();

        self::assertFalse($inTheWay?->isManager);
        self::assertSame(sprintf(
            'WHMCS has given the id of this portal\'s deleted service to service #%d. Click "Unlink (keeps the '
            . 'portal)" on that service first, then import the portal.',
            $serviceId,
        ), $inTheWay->why);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, 1?: string}> What became of the portal's service, and its
     *     product's module now.
     */
    public static function servicesThatCannotUnlinkIt(): iterable
    {
        yield 'its id went to web hosting' => [['orderid' => 900], 'cpanel'];
        yield 'its id went to a product without a module' => [['orderid' => 900], ''];
        yield 'it was moved to another product and ended' => [['domainstatus' => 'Cancelled'], 'cpanel'];
    }

    /**
     * @param array<string, mixed> $service
     */
    #[Test]
    #[DataProvider('servicesThatCannotUnlinkIt')]
    public function nobodyIsToldToUnlinkAPortalWhereNoButtonDoes(array $service, string $module): void
    {
        $serviceId = $this->insertService();
        $this->link($serviceId, self::TENANT);
        $productId = WhmcsCatalogueSchema::insertProduct('Other', $module);
        Capsule::table('tblhosting')->update($service + ['packageid' => $productId]);

        self::assertNull($this->inTheWay());
    }

    #[Test]
    public function aPortalRecordedAsDeletedForAnEndedServiceIsNobodys(): void
    {
        $this->link($this->insertService(status: 'Terminated'), self::TENANT, ServiceLink::STATE_TERMINATED);

        self::assertNull($this->inTheWay());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}> What else the plugin recorded of the service.
     */
    public static function linksOfADeletedPortal(): iterable
    {
        yield 'as this version leaves it' => [[]];
        yield 'as version 1.1.0 did once Sign.net never answered its next Create' => [
            ['attempt_state' => ServiceLink::ATTEMPT_UNKNOWN, 'hostname' => 'sign.next.test'],
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    #[Test]
    #[DataProvider('linksOfADeletedPortal')]
    public function aPortalRecordedAsDeletedMayStillBeItsClientsWhileWhmcsBillsThem(array $row): void
    {
        $serviceId = $this->insertService();
        $this->link($serviceId, self::TENANT, ServiceLink::STATE_TERMINATED);
        Capsule::table(Schema::SERVICES)->update($row + ['updated_at' => time()]);

        $inTheWay = $this->inTheWay();

        self::assertFalse($inTheWay?->isManager);
        self::assertSame(sprintf(
            'Service #%d (Active) had this portal until it was recorded as deleted, and WHMCS may still bill its '
            . 'client for it. If the portal is still theirs, put the tenant id %s in the service\'s Username, choose '
            . 'the Sign.net server, save, and click "Link existing portal". If it is not, set the service\'s Status '
            . 'to Cancelled, then import the portal.',
            $serviceId,
            self::TENANT,
        ), $inTheWay->why);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function endedStatuses(): iterable
    {
        yield 'Cancelled' => ['Cancelled'];
        yield 'Terminated' => ['Terminated'];
        yield 'Fraud' => ['Fraud'];
    }

    #[Test]
    #[DataProvider('endedStatuses')]
    public function aPortalWhoseServiceWhmcsEndedIsBilledByNobody(string $status): void
    {
        $serviceId = $this->insertService(status: $status);
        $this->link($serviceId, self::TENANT);

        $inTheWay = $this->inTheWay();

        self::assertFalse($inTheWay?->isManager);
        self::assertSame(sprintf(
            'Service #%d (%s) is still linked to this portal, but WHMCS no longer bills it. To bill the portal again, '
            . 'for the same client or another, click "Unlink (keeps the portal)" on that service first, then import '
            . 'the portal.',
            $serviceId,
            $status,
        ), $inTheWay->why);
    }

    /**
     * @return iterable<string, array{0: string, 1?: string}> Domain and Username.
     */
    public static function waysToNameThePortal(): iterable
    {
        yield 'its address' => [self::HOST];
        yield 'its custom domain' => [self::CUSTOM_DOMAIN];
        yield 'its address, pasted from a browser' => ['https://' . self::HOST . '/'];
        yield 'one of its pages' => ['https://' . self::HOST . '/login'];
        yield 'its address, ending a sentence' => [self::HOST . '.'];
        yield 'its custom domain, as a web address' => ['http://' . self::CUSTOM_DOMAIN];
        yield 'its tenant id' => ['', self::TENANT];
        yield 'its tenant id beside another address' => ['other.acme.test', self::TENANT];
    }

    #[Test]
    #[DataProvider('waysToNameThePortal')]
    public function aServiceThatNamesThePortalIsInTheWay(string $domain, string $username = ''): void
    {
        $serviceId = $this->insertService(domain: $domain);
        Capsule::table('tblhosting')->where('id', $serviceId)->update(['username' => $username]);

        self::assertSame(sprintf(
            'Service #%d (Active) of Acme & Co (#7) already has this portal\'s address or tenant id, so importing '
            . 'would bill it twice. Anyone can order an address. If the portal is this client\'s, put the tenant id '
            . '%s in the service\'s Username, choose the Sign.net server, save, and click "Link existing portal": they '
            . 'then control the portal. If it is not, correct the service\'s Portal address, Domain and Username '
            . 'first, or set its Status to Cancelled if they no longer have it.',
            $serviceId,
            self::TENANT,
        ), $this->inTheWay()?->why);
    }

    /**
     * @return iterable<string, array{string, string}> The module of the service's product, and what to do first.
     */
    public static function productsWithoutTheButton(): iterable
    {
        yield 'none' => ['', 'link its product to a package on the Packages tab'];
        yield 'another' => ['cpanel', 'move the service to a product that sells one of your packages'];
    }

    #[Test]
    #[DataProvider('productsWithoutTheButton')]
    public function aServiceOnAProductOfAnotherModuleGetsTheButtonFirst(string $module, string $first): void
    {
        $serviceId = $this->insertService(productId: WhmcsCatalogueSchema::insertProduct('Signing', $module));
        Capsule::table('tblhosting')->where('id', $serviceId)->update(['username' => self::TENANT]);

        self::assertStringContainsString(
            sprintf('client\'s, %s, then put the tenant id', $first),
            $this->inTheWay()->why ?? '',
        );
    }

    #[Test]
    public function aServiceWhoseProductIsGoneIsInTheWay(): void
    {
        $serviceId = $this->insertService(domain: self::HOST);
        Capsule::table('tblproducts')->delete();

        self::assertSame($serviceId, $this->inTheWay()?->serviceId);
    }

    #[Test]
    public function aServiceOfAnotherModuleOnItsAddressIsNot(): void
    {
        $this->insertService(domain: self::HOST, productId: WhmcsCatalogueSchema::insertProduct('Hosting', 'cpanel'));

        self::assertNull($this->inTheWay());
    }

    #[Test]
    public function aServiceWhmcsEndedIsNot(): void
    {
        $this->order(self::HOST, $this->insertService(domain: self::HOST, status: 'Cancelled'));

        self::assertNull($this->inTheWay());
    }

    #[Test]
    public function ofSeveralServicesTheOldestIsNamed(): void
    {
        $first = $this->insertService(domain: self::HOST);
        $this->insertService(domain: self::HOST);

        self::assertSame($first, $this->inTheWay()?->serviceId);
    }

    #[Test]
    public function aServiceUnlinkedFromAnotherPortalOnItsAddressIsNot(): void
    {
        $serviceId = $this->insertService(domain: 'moved.acme.test');
        $this->link($serviceId, null, ServiceLink::STATE_UNLINKED);

        self::assertNull($this->inTheWay());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function ordersForThePortalsAddress(): iterable
    {
        yield 'as Sign.net stores it' => [self::HOST];
        yield 'as a browser shows it' => ['https://Sign.Acme.test/login'];
        yield 'its custom domain' => [self::CUSTOM_DOMAIN];
    }

    #[Test]
    #[DataProvider('ordersForThePortalsAddress')]
    public function anOrderForAPortalOnItsAddressIsInTheWay(string $ordered): void
    {
        $serviceId = $this->insertService(status: 'Pending');
        $this->order($ordered, $serviceId);

        $why = $this->inTheWay()->why ?? '';

        self::assertStringStartsWith(
            sprintf('Service #%d (Pending) of Acme & Co (#7) already has this portal\'s address', $serviceId),
            $why,
        );
        self::assertStringEndsWith(
            ' If an import made it more than five minutes ago, it was cut off: cancel its order, then import the '
                . 'portal again.',
            $why,
        );
    }

    #[Test]
    public function anOrderWhoseCreateFailedIsNoImports(): void
    {
        $serviceId = $this->insertService(status: 'Pending');
        $this->order(self::HOST, $serviceId);
        $this->link($serviceId, null);

        self::assertStringEndsWith(' if they no longer have it.', $this->inTheWay()->why ?? '');
    }

    #[Test]
    public function anOrderForAnotherAddressIsNotInTheWay(): void
    {
        $serviceId = $this->insertService(status: 'Pending');
        // Its Create failed on the portal's address, and the order has been given another since.
        $this->link($serviceId, null);
        $this->order('other.acme.test', $serviceId);
        $this->order('', $this->insertService(status: 'Pending'));

        self::assertNull($this->inTheWay());
    }

    #[Test]
    public function ofTwoAddressFieldsTheOneCreateReadsCounts(): void
    {
        $serviceId = $this->insertService(status: 'Pending');
        $this->order('other.acme.test', $serviceId);
        $this->order(self::HOST, $serviceId, 'portal_host|Your address');

        self::assertSame($serviceId, $this->inTheWay()?->serviceId);
    }

    #[Test]
    public function whatWasEnteredForAProductTheServiceHasLeftIsNotItsAddress(): void
    {
        $serviceId = $this->insertService(status: 'Pending');
        $this->order(self::HOST, $serviceId);
        $movedTo = WhmcsCatalogueSchema::insertProduct('Bigger portal', 'signnet');
        Capsule::table('tblhosting')->where('id', $serviceId)->update(['packageid' => $movedTo]);

        self::assertNull($this->inTheWay());
    }

    #[Test]
    public function anOrderWithTheIdOfADeletedServiceIsInTheWayWhateverPortalThatOneLeft(): void
    {
        $serviceId = $this->insertService(status: 'Pending');
        $this->link($serviceId, 'ffffffffffffffffffffffffffffffff');
        $this->giveItsIdToANewerService();
        $this->order(self::HOST, $serviceId);

        self::assertSame($serviceId, $this->inTheWay()?->serviceId);
    }

    #[Test]
    public function aServiceThatHasAnotherPortalNowIsNot(): void
    {
        $serviceId = $this->insertService(domain: 'moved.acme.test');
        $this->order(self::HOST, $serviceId);
        $this->link($serviceId, 'ffffffffffffffffffffffffffffffff');

        self::assertNull($this->inTheWay());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function addressesOfAnOrderInDoubt(): iterable
    {
        yield 'the same address' => [self::HOST];
        yield 'another by now' => ['other.acme.test'];
    }

    #[Test]
    #[DataProvider('addressesOfAnOrderInDoubt')]
    public function aServiceWhoseCreateMayHaveMadeThePortalIsInTheWay(string $ordered): void
    {
        $serviceId = $this->insertService(status: 'Pending');
        $this->order($ordered, $serviceId);
        $this->saveInDoubt($serviceId, self::HOST);

        self::assertSame(sprintf(
            'Service #%d of Acme & Co (#7) may have made this portal: Sign.net never answered its Create. Run Create '
            . 'on that service again. If it made the portal, that links the two.',
            $serviceId,
        ), $this->inTheWay()?->why);
    }

    #[Test]
    public function soIsOneWhoseCreateMayHaveMadeAnotherPortal(): void
    {
        $serviceId = $this->insertService(status: 'Pending');
        $this->order(self::HOST, $serviceId);
        $this->saveInDoubt($serviceId, 'other.acme.test');

        $why = $this->inTheWay()->why ?? '';

        self::assertStringStartsWith(sprintf('Service #%d (Pending) of Acme & Co (#7) already has', $serviceId), $why);
        self::assertStringEndsWith(' if they no longer have it.', $why);
    }

    #[Test]
    public function aCreateForItsCustomDomainCannotHaveMadeIt(): void
    {
        $serviceId = $this->insertService(status: 'Pending');
        $this->order('other.acme.test', $serviceId);
        $this->saveInDoubt($serviceId, self::CUSTOM_DOMAIN);

        self::assertNull($this->inTheWay());
    }

    #[Test]
    public function aServiceMovedOffTheModuleIsNotToRunItsCreate(): void
    {
        $productId = WhmcsCatalogueSchema::insertProduct('Signing', '');
        $serviceId = $this->insertService(domain: self::HOST, productId: $productId);
        $this->saveInDoubt($serviceId, self::HOST);

        self::assertStringContainsString(
            'client\'s, link its product to a package on the Packages tab, then put the tenant id',
            $this->inTheWay()->why ?? '',
        );
    }

    /**
     * @return iterable<string, array{string, string}> What the service says, and what the list says then.
     */
    public static function unfinishedImports(): iterable
    {
        yield 'running, or cut off' => [
            PortalImport::RUNNING,
            'This portal is being imported to service #%d of Acme & Co (#7). If that began more than five minutes ago, '
                . 'it was cut off: cancel that service\'s order, then import the portal again.',
        ];
        yield 'stopped' => [
            PortalImport::STOPPED,
            'The import of this portal to service #%d of Acme & Co (#7) did not finish. Cancel that service\'s order, '
                . 'then import the portal again.',
        ];
    }

    #[Test]
    #[DataProvider('unfinishedImports')]
    public function theServiceOfAnUnfinishedImportIsInTheWay(string $lastError, string $why): void
    {
        $serviceId = $this->insertService();
        $link = new ServiceLink($serviceId, 1, hostname: self::HOST, lastError: $lastError);
        (new ServiceRepository())->save($link);

        $inTheWay = $this->inTheWay();

        self::assertFalse($inTheWay?->isManager);
        self::assertSame(sprintf($why, $serviceId), $inTheWay->why);
    }

    #[Test]
    public function aNewerServiceWithTheIdOfAnUnfinishedImportsIsNoImports(): void
    {
        $serviceId = $this->insertService(status: 'Pending');
        $link = new ServiceLink($serviceId, 1, hostname: self::HOST, lastError: PortalImport::STOPPED);
        (new ServiceRepository())->save($link);
        $this->giveItsIdToANewerService();

        self::assertNull($this->inTheWay());

        $this->order(self::HOST, $serviceId);

        self::assertStringStartsWith(
            sprintf('Service #%d (Pending) of Acme & Co (#7) already has this portal\'s address', $serviceId),
            $this->inTheWay()->why ?? '',
        );
    }

    private function inTheWay(): ?ServiceInTheWay
    {
        return (new PortalServices(new ServiceRepository()))->inTheWayOf(
            new PrivateLabelSummary(self::TENANT, self::HOST, 'Active', customDomain: self::CUSTOM_DOMAIN),
        );
    }

    private function insertService(string $domain = '', string $status = 'Active', ?int $productId = null): int
    {
        return Capsule::table('tblhosting')->insertGetId([
            'userid' => 7,
            'orderid' => 500,
            'packageid' => $productId ?? $this->portalProduct,
            'domain' => $domain,
            'domainstatus' => $status,
        ]);
    }

    /** WHMCS can do that once the service is deleted. */
    private function giveItsIdToANewerService(): void
    {
        Capsule::table('tblhosting')->update(['orderid' => 900]);
    }

    private function saveInDoubt(int $serviceId, string $hostname): void
    {
        $inDoubt = new ServiceLink($serviceId, 1, hostname: $hostname, attemptState: ServiceLink::ATTEMPT_UNKNOWN);
        (new ServiceRepository())->save($inDoubt);
    }

    private function order(string $address, int $serviceId, string $field = 'Portal address'): void
    {
        $fieldId = WhmcsCatalogueSchema::insertCustomField($this->portalProduct, $field);
        WhmcsCatalogueSchema::insertCustomFieldValue($fieldId, $serviceId, $address);
    }

    private function link(int $serviceId, ?string $tenantId, ?string $state = null): void
    {
        (new ServiceRepository())->save(new ServiceLink(
            $serviceId,
            1,
            $tenantId,
            self::HOST,
            state: $state ?? ($tenantId === null ? ServiceLink::STATE_PENDING : ServiceLink::STATE_ACTIVE),
        ));
    }
}
