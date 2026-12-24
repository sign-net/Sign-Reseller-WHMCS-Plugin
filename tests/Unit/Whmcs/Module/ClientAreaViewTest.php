<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\ResellerApi\Model\PrivateLabel;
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

    #[Test]
    public function itDoesNotCallAPortalItCouldNotLoadOneBeingSetUp(): void
    {
        $link = new ServiceLink(serviceId: 7, serverId: 1, tenantId: 'tenant-1', hostname: 'sign.acme.test');

        $view = ClientAreaView::variables(7, $link, null, true, 'Active');

        self::assertSame(['unavailable', 'Unavailable'], [$view['state'], $view['stateLabel']]);
    }

    #[Test]
    public function itSaysAServiceWithNoPortalYetIsBeingSetUp(): void
    {
        $view = ClientAreaView::variables(7, new ServiceLink(serviceId: 7, serverId: 1), null, false, 'Pending');

        self::assertSame('setting_up', $view['state']);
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
