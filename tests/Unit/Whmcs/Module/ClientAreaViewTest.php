<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Module\ClientAreaView;

/**
 * What the customer's Overview shows.
 */
final class ClientAreaViewTest extends TestCase
{
    /** A portal nobody has suspended. */
    private const ACTIVE = [
        'status' => 'Active',
        'suspendedAt' => null,
        'suspendedBy' => null,
        'suspendReason' => null,
    ];

    protected function setUp(): void
    {
        WhmcsFake::reset();
    }

    /**
     * @return iterable<string, array{string, string, string}> The link's state, WHMCS's status for the service, and
     *     the state the customer sees.
     */
    public static function portalsThatCouldNotBeRead(): iterable
    {
        yield 'an active one' => [ServiceLink::STATE_ACTIVE, 'Active', 'unavailable'];
        yield 'that of a service WHMCS has ended' => [ServiceLink::STATE_ACTIVE, 'Cancelled', 'unavailable'];
        yield 'one its link knows is suspended' => [ServiceLink::STATE_SUSPENDED, 'Suspended', 'suspended'];
    }

    #[Test]
    #[DataProvider('portalsThatCouldNotBeRead')]
    public function itDoesNotSayAPortalItCouldNotReadIsMissingOrBeingSetUp(
        string $linkState,
        string $whmcsStatus,
        string $shown,
    ): void {
        $link = new ServiceLink(
            serviceId: 7,
            serverId: 1,
            tenantId: 'tenant-1',
            hostname: 'sign.acme.test',
            state: $linkState,
        );

        $view = ClientAreaView::variables(7, $link, null, true, $whmcsStatus);

        self::assertSame([$shown, ucfirst($shown)], [$view['state'], $view['stateLabel']]);
    }

    #[Test]
    public function itSaysAServiceWithNoPortalYetIsBeingSetUp(): void
    {
        $view = ClientAreaView::variables(7, new ServiceLink(serviceId: 7, serverId: 1), null, false, 'Pending');

        self::assertSame(['setting_up', 'Setting up'], [$view['state'], $view['stateLabel']]);
    }

    #[Test]
    #[DataProvider('servicesWithoutAPortalToCome')]
    public function itPromisesNoPortalToAServiceThatIsNotGettingOne(string $linkState, string $whmcsStatus): void
    {
        $link = new ServiceLink(
            serviceId: 7,
            serverId: 1,
            hostname: 'sign.acme.test',
            portalName: 'Acme',
            state: $linkState,
        );

        $view = ClientAreaView::variables(7, $link, null, false, $whmcsStatus);

        self::assertSame(['no_portal', 'No portal'], [$view['state'], $view['stateLabel']]);
        self::assertSame(['', '', null], [$view['portalName'], $view['hostname'], $view['portalUrl']]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function servicesWithoutAPortalToCome(): iterable
    {
        yield 'the portal was unlinked' => [ServiceLink::STATE_UNLINKED, 'Active'];
        yield 'the order was cancelled before it had one' => [ServiceLink::STATE_PENDING, 'Cancelled'];
        yield 'the order was a fraud' => [ServiceLink::STATE_PENDING, 'Fraud'];
        yield 'the service was terminated without one' => [ServiceLink::STATE_PENDING, 'Terminated'];
    }

    #[Test]
    public function itAsksForNoDnsRecordsWhileThePortalIsSuspended(): void
    {
        $link = new ServiceLink(serviceId: 7, serverId: 1, tenantId: 'tenant-1', hostname: 'sign.acme.test');
        $label = PrivateLabel::fromArray([
            'status' => 'Suspended',
            'suspendedAt' => 1_700_000_000_000,
            'suspendedBy' => 'reseller',
            'suspendReason' => null,
        ] + ApiFixtures::privateLabel());

        $view = ClientAreaView::variables(7, $link, $label, false, 'Suspended');

        self::assertSame(['suspended', []], [$view['state'], $view['dnsRecords']]);
    }

    #[Test]
    public function itOffersCheckAgainForAnAddressNotConnectedYetThoughThereAreNoRecordsToShow(): void
    {
        $link = new ServiceLink(serviceId: 7, serverId: 1, tenantId: 'tenant-1', hostname: 'sign.acme.test');
        $unattached = ['attached' => false, 'verified' => false, 'records' => [], 'note' => null];
        $label = PrivateLabel::fromArray(['domainSetup' => $unattached, ...self::ACTIVE] + ApiFixtures::privateLabel());

        $view = ClientAreaView::variables(7, $link, $label, false, 'Active');

        self::assertSame(['dns_pending', [], true], [$view['state'], $view['dnsRecords'], $view['canCheckAgain']]);
        self::assertSame('DNS pending', $view['stateLabel']);
    }

    #[Test]
    public function aPortalThatWasLiveStaysUsableWhileSignNetCannotConfirmItsDns(): void
    {
        $inPlace = ['type' => 'CNAME', 'name' => 'sign.acme.test', 'value' => 'first.example.net'];
        $guessed = ['value' => 'guess.example.net'] + $inPlace;
        $view = self::view(
            ['attached' => false, 'verified' => false, 'records' => [$guessed], 'note' => 'Could not read the host.'],
            ['attached' => true, 'verified' => true, 'records' => [$inPlace], 'note' => null],
        );

        self::assertSame(['active', true], [$view['state'], $view['showLinks']]);
        self::assertSame([true, true], [$view['isDnsUnconfirmed'], $view['canCheckAgain']]);
        self::assertSame([$inPlace], $view['dnsRecords'], 'The records that were in place, not Sign.net\'s guess.');
    }

    #[Test]
    #[DataProvider('statusesOfALivePortal')]
    public function aClientReachesTheirPortalWhileWhmcsSaysTheServiceIsTheirs(string $whmcsStatus, bool $isShown): void
    {
        $setup = ['attached' => true, 'verified' => true, 'records' => [], 'note' => null];
        $label = PrivateLabel::fromArray(['domainSetup' => $setup, ...self::ACTIVE] + ApiFixtures::privateLabel());
        $link = new ServiceLink(7, 1, 'tenant-1', hostname: 'sign.acme.test', state: ServiceLink::STATE_ACTIVE);

        $view = ClientAreaView::variables(7, $link, $label, false, $whmcsStatus);

        self::assertSame(['active', $isShown], [$view['state'], $view['showLinks']]);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function statusesOfALivePortal(): iterable
    {
        yield 'billed' => ['Active', true];
        yield 'paid in full' => ['Completed', true];
        yield 'ended' => ['Cancelled', false];
    }

    #[Test]
    public function aLivePortalAsksForNothing(): void
    {
        $live = [
            'attached' => true,
            'verified' => true,
            'records' => [['type' => 'CNAME', 'name' => 'sign.acme.test', 'value' => 'first.example.net']],
            'note' => null,
        ];

        $view = self::view($live, $live);

        self::assertSame(['active', true], [$view['state'], $view['showLinks']]);
        self::assertSame(
            [false, false, []],
            [$view['isDnsUnconfirmed'], $view['canCheckAgain'], $view['dnsRecords']],
        );
    }

    /**
     * What the customer sees of an active portal whose domain setup Sign.net reports as $setup, while its link
     * holds $stored.
     *
     * @param array<string, mixed> $setup
     * @param array<string, mixed> $stored
     *
     * @return array<string, mixed>
     */
    private static function view(array $setup, array $stored): array
    {
        $link = new ServiceLink(
            serviceId: 7,
            serverId: 1,
            tenantId: 'tenant-1',
            hostname: 'sign.acme.test',
            domainSetup: $stored,
        );
        $label = PrivateLabel::fromArray(['domainSetup' => $setup, ...self::ACTIVE] + ApiFixtures::privateLabel());

        return ClientAreaView::variables(7, $link, $label, false, 'Active');
    }

    #[Test]
    public function itListsOneCnamePerNameBecauseANameHoldsOnlyOne(): void
    {
        $label = PrivateLabel::fromArray(['domainSetup' => [
            'attached' => true,
            'verified' => false,
            'records' => [
                ['type' => 'CNAME', 'name' => 'sign.acme.test', 'value' => 'first.example.net'],
                ['type' => 'CNAME', 'name' => 'sign.acme.test', 'value' => 'second.example.net'],
                ['type' => 'TXT', 'name' => '_verify.acme.test', 'value' => 'token'],
                ['type' => 'TXT', 'name' => '_verify.acme.test', 'value' => 'other-token'],
            ],
            'note' => null,
        ], ...self::ACTIVE] + ApiFixtures::privateLabel());

        $link = new ServiceLink(serviceId: 7, serverId: 1, tenantId: 'tenant-1', hostname: 'sign.acme.test');

        $records = ClientAreaView::variables(7, $link, $label, false, 'Active')['dnsRecords'];

        self::assertSame([
            ['type' => 'CNAME', 'name' => 'sign.acme.test', 'value' => 'first.example.net'],
            ['type' => 'TXT', 'name' => '_verify.acme.test', 'value' => 'token'],
            ['type' => 'TXT', 'name' => '_verify.acme.test', 'value' => 'other-token'],
        ], $records);
    }
}
