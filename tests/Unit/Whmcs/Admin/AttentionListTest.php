<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Model\AssignedPackage;
use SignNet\ResellerApi\Model\PrivateLabelSummary;
use SignNet\ResellerApi\Model\TenantStatus;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Tests\Support\WhmcsCatalogueSchema;
use SignNet\Whmcs\Admin\Dashboard\AttentionItem;
use SignNet\Whmcs\Admin\Dashboard\AttentionList;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use WHMCS\Database\Capsule;

final class AttentionListTest extends DatabaseTestCase
{
    private const CLIENT_ID = 7;
    private const SERVER_ID = 1;

    private int $portalProduct;

    protected function setUp(): void
    {
        parent::setUp();
        $this->portalProduct = WhmcsCatalogueSchema::insertProduct('Team portal', 'signnet');
    }

    #[Test]
    public function itListsOrdersHeldOverTheAllowanceWithTheirWarnings(): void
    {
        $this->service(104, 'Pending', [
            'packageState' => ServiceLink::PACKAGE_HELD,
            'heldWarnings' => ['Seats: 10 requested, 4 left.'],
        ]);

        $items = (new AttentionList())->build([], []);

        self::assertSame(['#104 Order held: it would go over your Sign.net allowance'], self::summaries($items));
        self::assertSame('Seats: 10 requested, 4 left.', $items[0]->details[0]);
        self::assertSame('clientsservices.php?userid=7&id=104', $items[0]->serviceUrl());
    }

    #[Test]
    public function itListsProvisioningThatFailedOrIsInDoubt(): void
    {
        $this->service(105, 'Pending', [
            'attemptState' => ServiceLink::ATTEMPT_FAILED,
            'lastError' => 'That portal address is already in use on Sign.net.',
        ]);
        $this->service(106, 'Pending', [
            'attemptState' => ServiceLink::ATTEMPT_UNKNOWN,
            'lastError' => 'Sign.net did not confirm that the portal was created.',
        ]);

        $items = (new AttentionList())->build([], []);

        self::assertSame(['#105 Provisioning failed', '#106 Provisioning in doubt'], self::summaries($items));
        self::assertSame(['That portal address is already in use on Sign.net.'], $items[0]->details);
        self::assertSame([
            'Sign.net did not confirm that the portal was created.',
            'Sign.net\'s answer never arrived. Create looks for the portal first, and adopts it if Sign.net made it.',
        ], $items[1]->details);
    }

    #[Test]
    public function anEndedServiceInDoubtIsSentToTerminateRatherThanCreate(): void
    {
        $this->service(108, 'Cancelled', [
            'attemptState' => ServiceLink::ATTEMPT_UNKNOWN,
            'lastError' => 'Sign.net did not confirm that the portal was created. Running Create again is safe.',
        ]);

        $items = (new AttentionList())->build([], []);

        self::assertSame(['#108 Provisioning in doubt'], self::summaries($items));
        self::assertSame(
            ['Sign.net\'s answer never arrived, so a portal may exist. Run Terminate on the service: it looks for '
                . 'that portal. Create would make one if there is none.'],
            $items[0]->details,
        );
    }

    #[Test]
    public function itListsPortalsWhosePlanWasNotApplied(): void
    {
        $refusal = 'Not deleted: deleting a portal is permanent, and this product …';
        $failed = ['packageState' => ServiceLink::PACKAGE_FAILED, 'lastError' => 'The package PRO is archived.'];
        $this->service(134, 'Active', self::live('t-134', $failed));
        $this->service(135, 'Pending', self::live('t-135', $failed));
        $this->service(136, 'Suspended', self::live('t-136', ['lastError' => $refusal] + $failed));

        $items = (new AttentionList())->build([], []);

        self::assertSame([
            '#134 Package or add-ons not applied',
            '#135 Package or add-ons not applied',
            '#136 Package or add-ons not applied',
            '#136 Termination refused, portal still live',
        ], self::summaries($items));
        self::assertSame(['The package PRO is archived.', 'Run Apply plan on the service.'], $items[0]->details);
        self::assertSame(['The package PRO is archived.', 'Run Create again on the service.'], $items[1]->details);
        self::assertSame(['Run Apply plan on the service.'], $items[2]->details, 'The refusal is not its reason.');
    }

    #[Test]
    #[DataProvider('billedStatuses')]
    public function itListsBilledPortalsThatHoldNoPackage(string $whmcsStatus, string $status): void
    {
        $items = $this->comparePackage(self::holding(null, false, $status), $whmcsStatus);

        self::assertSame(['#139 Portal holds no package'], self::summaries($items));
        self::assertSame(
            ['Its people cannot make templates until it has one, and what else they use comes straight from your '
                . 'allowance. Run Apply plan on the service.'],
            $items[0]->details,
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function billedStatuses(): iterable
    {
        yield 'active' => ['Active', TenantStatus::ACTIVE];
        yield 'suspended' => ['Suspended', TenantStatus::SUSPENDED];
    }

    #[Test]
    public function itListsPortalsThatHoldAnotherPackageThanTheirProductSells(): void
    {
        $items = $this->comparePackage(self::holding(new AssignedPackage('pkg-2', 'PRO', 'Professional'), true));

        self::assertSame(['#139 Portal holds another package than its product sells'], self::summaries($items));
        self::assertSame(
            ['Sign.net lists it with Professional (PRO). Run Apply plan on the service to give it the package its '
                . 'product sells, or change the service\'s product.'],
            $items[0]->details,
        );
    }

    #[Test]
    public function itListsPortalsThatHoldAPackageOfAnotherResellerAccount(): void
    {
        $items = $this->comparePackage(self::holding(null, true));

        self::assertSame(['#139 Portal holds a package of another reseller account'], self::summaries($items));
        self::assertSame(
            ['The reseller account it was in before assigned that package, so the one its product sells cannot be '
                . 'applied. Only Sign.net can end it: contact Sign.net support.'],
            $items[0]->details,
        );
    }

    /**
     * @param array<string, mixed> $link What else the plugin recorded of the portal.
     */
    #[Test]
    #[DataProvider('packagesThatNeedNothing')]
    public function itLeavesAPackageOutThatNeedsNothing(
        PrivateLabelSummary $portal,
        string $whmcsStatus = 'Active',
        array $link = [],
        string $module = 'signnet',
    ): void {
        $items = $this->comparePackage($portal, $whmcsStatus, $link, $module);

        self::assertStringNotContainsString('Portal holds', implode(' ', self::summaries($items)));
    }

    /**
     * @return iterable<string, array{0: PrivateLabelSummary, 1?: string, 2?: array<string, mixed>, 3?: string}>
     */
    public static function packagesThatNeedNothing(): iterable
    {
        $none = self::holding(null, false);
        $other = self::holding(new AssignedPackage('pkg-2', 'PRO', 'Professional'), true);
        yield 'its product\'s' => [self::holding(new AssignedPackage('pkg-1', 'STARTER', 'Starter'), true)];
        yield 'an answer that does not say' => [self::holding(null, null)];
        yield 'of a service nobody pays for' => [$none, 'Completed'];
        yield 'of a service WHMCS has ended' => [$none, 'Cancelled'];
        yield 'a change listed as held' => [$other, 'Active', ['packageState' => ServiceLink::PACKAGE_HELD]];
        yield 'a change listed as failed' => [$none, 'Active', ['packageState' => ServiceLink::PACKAGE_FAILED]];
        yield 'of another module\'s product' => [$other, 'Active', [], 'cpanel'];
    }

    #[Test]
    public function itListsAnyOtherActionThatFailed(): void
    {
        $this->service(137, 'Active', self::live('t-137', ['lastError' => 'The portal address was not changed.']));

        $items = (new AttentionList())->build([], []);

        self::assertSame(['#137 Last action failed'], self::summaries($items));
        self::assertSame(['The portal address was not changed.'], $items[0]->details);
    }

    #[Test]
    public function aChangeHeldOverTheAllowanceIsListedOnce(): void
    {
        $this->service(138, 'Active', self::live('t-138', [
            'packageState' => ServiceLink::PACKAGE_HELD,
            'heldWarnings' => ['seats: 10 needed, 4 left (6 over)'],
            'lastError' => 'Held: this goes past your Sign.net allowance.',
        ]));

        $items = (new AttentionList())->build([], []);

        self::assertSame(['#138 Order held: it would go over your Sign.net allowance'], self::summaries($items));
    }

    #[Test]
    public function anOrderSignNetRefusedAndThenHeldIsListedAsHeld(): void
    {
        $this->service(139, 'Pending', [
            'attemptState' => ServiceLink::ATTEMPT_FAILED,
            'packageState' => ServiceLink::PACKAGE_HELD,
            'heldWarnings' => ['seats: 10 needed, 4 left (6 over)'],
            'lastError' => 'Held: this goes past your Sign.net allowance.',
        ]);

        $items = (new AttentionList())->build([], []);

        self::assertSame(['#139 Order held: it would go over your Sign.net allowance'], self::summaries($items));
    }

    #[Test]
    public function itListsPortalsWhoseOwnerSignNetCouldNotEmail(): void
    {
        $this->service(108, 'Active', self::live('t-108', ['ownerNotEmailedAt' => 1_900_000_000]));

        $items = (new AttentionList())->build(self::listed(self::label('t-108', TenantStatus::ACTIVE)), []);

        self::assertSame(['#108 The owner was not emailed'], self::summaries($items));
        self::assertSame(
            ['The portal was created, but Sign.net could not send its owner the set-password email. Click "Resend '
                . 'owner invite" on the service.'],
            $items[0]->details,
        );
    }

    #[Test]
    public function itAsksForNoOwnerInviteOnceWhmcsHasEndedTheService(): void
    {
        $this->service(109, 'Cancelled', self::live('t-109', ['ownerNotEmailedAt' => 1_900_000_000]));

        $items = (new AttentionList())->build(self::listed(self::label('t-109', TenantStatus::ACTIVE)), []);

        self::assertSame(['#109 Cancelled in WHMCS, live in Sign.net'], self::summaries($items));
    }

    #[Test]
    public function itListsAnUnansweredCallThatVersionOneLeftOnATerminatedService(): void
    {
        $this->service(127, 'Terminated', ['attemptState' => ServiceLink::ATTEMPT_UNKNOWN] + self::deleted('t-127'));

        $items = (new AttentionList())->build([self::SERVER_ID => []], []);

        self::assertSame(['#127 Provisioning in doubt'], self::summaries($items));
    }

    #[Test]
    public function itListsPortalsWhoseAddressIsNotAttachedYet(): void
    {
        $this->service(107, 'Active', self::live('t-107', ['domainSetup' => ['attached' => false, 'records' => []]]));

        $items = (new AttentionList())->build(self::listed(self::label('t-107', TenantStatus::ACTIVE)), []);

        self::assertSame(['#107 Portal address not attached yet'], self::summaries($items));
    }

    #[Test]
    public function itListsPortalsWhoseAddressTheClientNeverConnected(): void
    {
        $domainSetup = ['attached' => true, 'verified' => false];
        $this->service(140, 'Active', self::live('t-140', ['domainSetup' => $domainSetup]));

        $items = (new AttentionList())->build(self::listed(self::unconnected(4)), []);

        self::assertSame(['#140 Portal address never connected'], self::summaries($items));
        self::assertSame(
            ['Sign.net has no record that portal140.acme.test ever pointed to the portal, so its people may be unable '
                . 'to open it. Open the service: Sign.net then checks the address again, and the page shows any DNS '
                . 'record the client still has to add.'],
            $items[0]->details,
        );
    }

    /**
     * @param array<string, mixed> $domainSetup What the plugin last recorded of the address.
     */
    #[Test]
    #[DataProvider('addressesThatNeedNothing')]
    public function itLeavesAnAddressOutThatNeedsNothing(
        PrivateLabelSummary $portal,
        string $whmcsStatus = 'Active',
        array $domainSetup = ['attached' => true, 'verified' => false],
    ): void {
        $this->service(140, $whmcsStatus, self::live('t-140', ['domainSetup' => $domainSetup]));

        $items = (new AttentionList())->build(self::listed($portal), []);

        self::assertStringNotContainsString('never connected', implode(' ', self::summaries($items)));
    }

    /**
     * @return iterable<string, array{0: PrivateLabelSummary, 1?: string, 2?: array<string, mixed>}>
     */
    public static function addressesThatNeedNothing(): iterable
    {
        yield 'Sign.net recorded that it works' => [self::unconnected(4, isHostVerified: true)];
        yield 'an answer that does not say' => [self::unconnected(4, isHostVerified: null)];
        yield 'a portal made two days ago' => [self::unconnected(2)];
        yield 'a portal of unknown age' => [
            new PrivateLabelSummary('t-140', 'portal140.acme.test', TenantStatus::ACTIVE, isHostVerified: false),
        ];
        yield 'a suspended service' => [self::unconnected(4), 'Suspended'];
        yield 'a suspended portal' => [self::unconnected(4, TenantStatus::SUSPENDED)];
        yield 'an ended service' => [self::unconnected(4), 'Terminated'];
        yield 'the plugin saw it work' => [self::unconnected(4), 'Active', ['attached' => true, 'verified' => true]];
        yield 'listed as not attached' => [self::unconnected(4), 'Active', ['attached' => false]];
    }

    #[Test]
    public function itListsPortalsWhmcsAndSignNetDisagreeAbout(): void
    {
        $this->service(101, 'Active', self::live('t-101'));
        $this->service(102, 'Suspended', self::live('t-102', ['state' => ServiceLink::STATE_SUSPENDED]));
        $this->service(103, 'Active', self::live('t-103'));

        $items = (new AttentionList())->build(self::listed(
            self::label('t-101', TenantStatus::SUSPENDED),
            self::label('t-102', TenantStatus::ACTIVE),
        ), []);

        self::assertSame([
            '#101 Suspended in Sign.net, Active in WHMCS',
            '#102 Suspended in WHMCS, active in Sign.net',
            '#103 Portal missing from Sign.net',
        ], self::summaries($items));
        self::assertSame(
            ['Sign.net no longer lists tenant t-103: it was deleted, or moved to another reseller account. Open the '
                . 'service to see which.'],
            $items[2]->details,
        );
    }

    #[Test]
    public function aPortalMissingFromSignNetIsListedOnceWhateverElseWasWrongWithIt(): void
    {
        $this->service(103, 'Suspended', self::live('t-103', [
            'state' => ServiceLink::STATE_SUSPENDED,
            'suspendedOutsideAt' => 1_900_000_000,
            'packageState' => ServiceLink::PACKAGE_HELD,
            'domainSetup' => ['attached' => false, 'records' => []],
            'ownerNotEmailedAt' => 1_900_000_000,
            'lastError' => 'Not deleted: deleting a portal is permanent, and this product …',
        ]));

        $items = (new AttentionList())->build([self::SERVER_ID => []], []);

        self::assertSame(['#103 Portal missing from Sign.net'], self::summaries($items));
    }

    #[Test]
    public function itListsServicesStillBilledForADeletedPortal(): void
    {
        $this->service(121, 'Active', self::deleted('t-121'));
        $this->service(122, 'Suspended', self::deleted('t-122'));
        $this->service(123, 'Cancelled', self::deleted('t-123'));

        $items = (new AttentionList())->build([self::SERVER_ID => []], []);

        self::assertSame(
            ['#121 Portal deleted, Active in WHMCS', '#122 Portal deleted, Suspended in WHMCS'],
            self::summaries($items),
        );
        self::assertSame(
            ['The client is still billed for a portal that no longer exists. Run Create on the service to give it a '
                . 'new one, or Terminate to end it.'],
            $items[0]->details,
        );
    }

    #[Test]
    public function itListsAPortalRecordedAsDeletedThatSignNetStillHas(): void
    {
        $this->service(124, 'Terminated', self::deleted('t-124'));

        $items = (new AttentionList())->build(self::listed(self::label('t-124', TenantStatus::ACTIVE)), []);

        self::assertSame(['#124 Deleted in WHMCS, live in Sign.net'], self::summaries($items));
        self::assertStringEndsWith(
            'To delete it, click "Link existing portal" on the service, then "Allow deletion", and run Terminate '
                . 'within an hour.',
            $items[0]->details[0],
        );
    }

    #[Test]
    public function itComparesAPortalOnlyWithItsOwnServersList(): void
    {
        $this->service(125, 'Active', self::live('t-125'));
        Capsule::table('tblhosting')->where('id', 125)->update(['server' => 2]);

        $otherServer = (new AttentionList())->build([self::SERVER_ID => []], []);
        $itsServer = (new AttentionList())->build([self::SERVER_ID => [], 2 => []], []);

        self::assertSame([], self::summaries($otherServer), 'Another server\'s list says nothing about it.');
        self::assertSame(['#125 Portal missing from Sign.net'], self::summaries($itsServer));
    }

    #[Test]
    public function itListsLivePortalsWhoseServiceWhmcsHasEnded(): void
    {
        $this->service(112, 'Cancelled', self::live('t-112', [
            'packageState' => ServiceLink::PACKAGE_HELD,
            'domainSetup' => ['attached' => false, 'records' => []],
        ]));
        $this->service(113, 'Terminated', self::live('t-113', [
            'state' => ServiceLink::STATE_SUSPENDED,
            'packageState' => ServiceLink::PACKAGE_FAILED,
            'lastError' => 'The package PRO is archived.',
        ]));
        $this->service(114, 'Fraud', self::live('t-114'));

        $items = (new AttentionList())->build(self::listed(
            self::label('t-112', TenantStatus::ACTIVE),
            self::label('t-113', TenantStatus::SUSPENDED),
            self::label('t-114', TenantStatus::ACTIVE),
        ), []);

        self::assertSame([
            '#112 Cancelled in WHMCS, live in Sign.net',
            '#113 Terminated in WHMCS, live in Sign.net',
            '#114 Fraud in WHMCS, live in Sign.net',
        ], self::summaries($items));
        self::assertSame(
            ['The portal was not deleted, so you are still billed for its package, and its users can sign in unless '
                . 'it is suspended. To delete it, click "Allow deletion" on the service, then run Terminate within an '
                . 'hour.'],
            $items[0]->details,
        );
        self::assertSame('clientsservices.php?userid=7&id=114', $items[2]->serviceUrl());
    }

    #[Test]
    public function itListsLivePortalsWhoseServiceWhmcsNeverActivated(): void
    {
        $this->service(148, 'Pending', self::live('t-148'));
        $this->service(149, 'Pending', self::live('t-149', ['packageState' => ServiceLink::PACKAGE_HELD]));

        $items = (new AttentionList())->build(self::listed(
            self::label('t-148', TenantStatus::ACTIVE),
            self::label('t-149', TenantStatus::ACTIVE),
        ), []);

        self::assertSame([
            '#148 Pending in WHMCS, live in Sign.net',
            '#149 Order held: it would go over your Sign.net allowance',
        ], self::summaries($items));
        self::assertSame(
            ['Run Create on the service: the portal then gets the package the service sells, and WHMCS activates the '
                . 'service and sends the client its welcome email.'],
            $items[0]->details,
        );
    }

    #[Test]
    public function itListsLivePortalsWhmcsWillNotInvoiceAgain(): void
    {
        $this->service(115, 'Completed', self::live('t-115'));
        $this->service(116, 'Completed', self::live('t-116', ['state' => ServiceLink::STATE_TERMINATED]));

        $items = (new AttentionList())->build(self::listed(self::label('t-115', TenantStatus::ACTIVE)), []);

        self::assertSame(['#115 Completed in WHMCS, live in Sign.net'], self::summaries($items));
        self::assertSame(
            ['WHMCS will not invoice the client for this service again, and you are still billed for its package. To '
                . 'go on billing the client, set the product\'s Recurring Cycles Limit to 0, then the service back to '
                . 'Active. To end the portal, click "Allow deletion" on the service, then run Terminate within an '
                . 'hour.'],
            $items[0]->details,
        );
    }

    #[Test]
    public function itListsPortalsATerminationLeftAlone(): void
    {
        $refused = ['lastError' => 'Not deleted: deleting a portal is permanent, and this product …'];
        $suspended = $refused + ['state' => ServiceLink::STATE_SUSPENDED];
        $this->service(130, 'Suspended', self::live('t-130', $suspended));
        $this->service(131, 'Active', self::live('t-131', $refused));

        $compared = (new AttentionList())->build(self::listed(
            self::label('t-130', TenantStatus::SUSPENDED),
            self::label('t-131', TenantStatus::ACTIVE),
        ), []);
        $unread = (new AttentionList())->build([], []);

        self::assertSame([
            '#130 Termination refused, portal still live',
            '#131 Termination refused, portal still live',
        ], self::summaries($compared));
        self::assertSame([$refused['lastError']], $compared[0]->details);
        self::assertSame(
            [$refused['lastError'], 'Its users can still sign in. Suspending the service stops that.'],
            $compared[1]->details,
        );
        self::assertEquals($compared, $unread, 'WHMCS knows this without Sign.net\'s list.');
    }

    #[Test]
    public function signNetsListDecidesWhetherUsersCanStillSignIn(): void
    {
        $refusal = 'Not deleted: deleting a portal is permanent, and this product …';
        $suspended = ['state' => ServiceLink::STATE_SUSPENDED, 'lastError' => $refusal];
        $this->service(144, 'Suspended', self::live('t-144', $suspended));

        $items = (new AttentionList())->build(self::listed(self::label('t-144', TenantStatus::ACTIVE)), []);

        self::assertSame([
            '#144 Suspended in WHMCS, active in Sign.net',
            '#144 Termination refused, portal still live',
        ], self::summaries($items));
        self::assertSame(
            [$refusal, 'Its users can still sign in. Suspending the service stops that.'],
            $items[1]->details,
        );
    }

    #[Test]
    public function onceDeletionIsAllowedItSaysSoInPlaceOfTheRefusal(): void
    {
        $refusal = 'Not deleted: deleting a portal is permanent, and this product …';
        $allowedAgo = static fn (int $seconds): array => [
            'lastError' => $refusal,
            'deletionAllowedAt' => time() - $seconds,
        ];
        $this->service(147, 'Active', self::live('t-147', $allowedAgo(1200)));
        $this->service(148, 'Active', self::live('t-148', $allowedAgo(3600)));

        $items = (new AttentionList())->build([], []);

        self::assertSame([
            '#147 Termination refused, portal still live',
            '#148 Termination refused, portal still live',
        ], self::summaries($items));
        self::assertSame([
            'Deletion is allowed for another 40 min. Run Terminate to delete the portal.',
            'Its users can still sign in. Suspending the service stops that.',
        ], $items[0]->details);
        self::assertSame($refusal, $items[1]->details[0], 'The hour is over.');
    }

    #[Test]
    public function itListsARefusedTerminationOnceWhenTheServiceEndedOrThePortalIsGone(): void
    {
        $refused = ['lastError' => 'Not deleted: deleting a portal is permanent, and this product …'];
        $this->service(132, 'Terminated', self::live('t-132', $refused));
        $this->service(133, 'Active', self::live('t-133', $refused));

        $items = (new AttentionList())->build(self::listed(self::label('t-132', TenantStatus::ACTIVE)), []);
        $unread = (new AttentionList())->build([], []);

        self::assertSame([
            '#132 Terminated in WHMCS, live in Sign.net',
            '#133 Portal missing from Sign.net',
        ], self::summaries($items));
        self::assertSame([
            '#132 Termination refused, portal still live',
            '#133 Termination refused, portal still live',
        ], self::summaries($unread), 'Without Sign.net\'s list, the refusal is all that is known.');
    }

    #[Test]
    public function itListsSuspendedServicesWhosePortalWasSuspendedOutsideWhmcs(): void
    {
        $outside = ['state' => ServiceLink::STATE_SUSPENDED, 'suspendedOutsideAt' => 1_900_000_000];
        $this->service(115, 'Suspended', self::live('t-115', $outside));
        $this->service(116, 'Active', self::live('t-116', $outside));
        $this->service(117, 'Suspended', self::live('t-117', ['state' => ServiceLink::STATE_SUSPENDED]));

        $items = (new AttentionList())->build(self::listed(
            self::label('t-115', TenantStatus::SUSPENDED),
            self::label('t-116', TenantStatus::SUSPENDED),
            self::label('t-117', TenantStatus::SUSPENDED),
        ), []);

        self::assertSame([
            '#115 Suspended outside WHMCS',
            '#116 Suspended in Sign.net, Active in WHMCS',
        ], self::summaries($items));
        self::assertSame(
            ['The portal holds a suspension made outside WHMCS, so WHMCS does not lift it when the client pays. If '
                . 'you made it in the Sign.net console, lift it there, or unsuspend the service from its page in '
                . 'WHMCS. If Sign.net made it, only Sign.net can lift it.'],
            $items[0]->details,
        );
    }

    #[Test]
    public function itLeavesOutASuspensionMadeOutsideWhmcsOnceSignNetListsThePortalActive(): void
    {
        $outside = ['state' => ServiceLink::STATE_SUSPENDED, 'suspendedOutsideAt' => 1_900_000_000];
        $this->service(120, 'Suspended', self::live('t-120', $outside));

        $whileListed = (new AttentionList())->build(self::listed(self::label('t-120', TenantStatus::ACTIVE)), []);
        $unlisted = (new AttentionList())->build([], []);

        self::assertSame(['#120 Suspended in WHMCS, active in Sign.net'], self::summaries($whileListed));
        self::assertSame(['#120 Suspended outside WHMCS'], self::summaries($unlisted), 'Without the list, it stays.');
    }

    #[Test]
    public function itListsLivePortalsWhoseServiceWasDeleted(): void
    {
        $refused = ['lastError' => 'Not deleted: deleting a portal is permanent, and this product …'];
        $this->service(108, null, self::live('t-108', $refused));
        $this->service(109, null, self::live('t-109'));

        $items = (new AttentionList())->build(self::listed(self::label('t-108', TenantStatus::ACTIVE)), []);

        self::assertSame(['#108 WHMCS service deleted, portal still live'], self::summaries($items));
        self::assertSame(
            ['Delete the portal (tenant t-108) in your Sign.net console, link it to another service, or import it on '
                . 'the Portals tab.'],
            $items[0]->details,
            'Not what stopped the service\'s last Terminate: there is no page left to run it from.',
        );
        self::assertNull($items[0]->serviceUrl());
    }

    #[Test]
    public function itListsAPortalThatADeletedServicesUnansweredCallMayHaveMade(): void
    {
        $this->inDoubt(141, null, 3600);
        $this->service(142, 'Active', self::live('t-142'));
        $another = self::label('t-142', TenantStatus::ACTIVE);

        $unread = (new AttentionList())->build([], []);
        $listed = (new AttentionList())->build(self::listed($another, self::onAddressOf141(3500)), []);

        self::assertSame(['#141 WHMCS service deleted, portal may exist'], self::summaries($unread));
        self::assertSame(
            ['Sign.net never answered the call that was to make its portal, so there may be one which no service '
                . 'manages. Look for its address in your Sign.net console: if it is there, delete it, link it to '
                . 'another service, or import it on the Portals tab.'],
            $unread[0]->details,
        );
        self::assertSame(['#141 WHMCS service deleted, portal may exist'], self::summaries($listed));
        self::assertSame(
            ['Sign.net never answered the call that was to make its portal. It has a portal on that address which no '
                . 'service manages (tenant t-141): delete it in your Sign.net console, link it to another service, or '
                . 'import it on the Portals tab.'],
            $listed[0]->details,
        );
    }

    #[Test]
    public function itSaysWhenToLookForAPortalSignNetMayStillBeMaking(): void
    {
        $this->inDoubt(141, null, 60);

        $items = (new AttentionList())->build([self::SERVER_ID => []], []);

        self::assertSame(['#141 WHMCS service deleted, portal may exist'], self::summaries($items));
        self::assertMatchesRegularExpression(
            '/^Sign\.net has not answered the call that was to make its portal, and may still make it\. Open this page '
                . 'again after \d{4}-\d\d-\d\d \d\d:\d\d UTC\.$/',
            $items[0]->details[0],
        );
    }

    #[Test]
    public function aDeletedServicesUnansweredCallIsForgottenOnceItIsKnownToHaveLeftNoPortal(): void
    {
        $this->inDoubt(141, null, 3600);

        self::assertSame([], (new AttentionList())->build([self::SERVER_ID => []], []), 'Sign.net made none.');
        self::assertSame(
            [],
            (new AttentionList())->build(self::listed(self::onAddressOf141(86400)), []),
            'The portal there is older than the call.',
        );
        $this->service(142, 'Active', self::live('t-141'));
        self::assertSame(
            [],
            (new AttentionList())->build(self::listed(self::onAddressOf141(3500)), []),
            'Another service manages the portal there.',
        );
    }

    #[Test]
    public function itListsTheLivePortalOfADeletedServiceWhoseIdWhmcsGaveToANewerOne(): void
    {
        $this->service(118, 'Active', self::live('t-118'));
        $this->service(119, 'Active', ['tenantId' => 't-119', 'state' => ServiceLink::STATE_TERMINATED]);
        Capsule::table('tblhosting')->whereIn('id', [118, 119])->update(['orderid' => 640]);

        $items = (new AttentionList())->build(self::listed(self::label('t-118', TenantStatus::ACTIVE)), []);

        self::assertSame(['#118 WHMCS service deleted, portal still live'], self::summaries($items));
        self::assertSame(
            ['WHMCS has given the deleted service\'s id to a newer service, which leaves this portal (tenant t-118) '
                . 'alone. Click "Unlink (keeps the portal)" on service #118. Then delete the portal in your Sign.net '
                . 'console, link it to another service, or import it on the Portals tab.'],
            $items[0]->details,
        );
        self::assertSame('clientsservices.php?userid=7&id=118', $items[0]->serviceUrl());
    }

    #[Test]
    public function itListsAPortalRecordedAsDeletedThatOutlivedItsService(): void
    {
        $this->service(118, null, self::deleted('t-118'));

        $items = (new AttentionList())->build(self::listed(self::label('t-118', TenantStatus::ACTIVE)), []);

        self::assertSame(['#118 WHMCS service deleted, portal still live'], self::summaries($items));
        self::assertStringStartsWith('Delete the portal (tenant t-118) in your', $items[0]->details[0]);
        self::assertSame([], (new AttentionList())->build(self::listed(), []), 'Sign.net deleted it too.');
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string, string}> The service's status, what the
     *     plugin recorded of the portal, the problem, and what to do.
     */
    public static function portalsOfServicesNowOfAnotherModule(): iterable
    {
        $live = 'WHMCS service not on a Sign.net product, portal still live';
        $free = 'Delete the portal (tenant t-141) in your Sign.net console, link it to another service, or import it '
            . 'on the Portals tab.';
        yield 'ended' => ['Cancelled', self::live('t-141'), $live, $free];
        yield 'recorded as deleted' => ['Active', self::deleted('t-141'), $live, $free];
        yield 'still billed' => [
            'Completed',
            self::live('t-141'),
            $live,
            'The service still has this portal (tenant t-141), and you are billed for its package, but the service\'s '
                . 'product gives it none of the buttons that manage a portal. Move the service to a product that sells '
                . 'one of your packages, or delete the portal in your Sign.net console.',
        ];
        yield 'its Create unanswered' => [
            'Pending',
            ['attemptState' => ServiceLink::ATTEMPT_UNKNOWN, 'attemptAt' => time() - 3600],
            'WHMCS service not on a Sign.net product, portal may exist',
            'Sign.net never answered the call that was to make its portal. It has a portal on that address which no '
                . 'service manages (tenant t-141): delete it in your Sign.net console, link it to another service, or '
                . 'import it on the Portals tab.',
        ];
    }

    /**
     * @param array<string, mixed> $link
     */
    #[Test]
    #[DataProvider('portalsOfServicesNowOfAnotherModule')]
    public function nobodyIsSentToAButtonAnotherModulesServiceDoesNotHave(
        string $status,
        array $link,
        string $problem,
        string $whatToDo,
    ): void {
        $this->service(141, $status, $link);
        $this->moveToWebHosting();

        $items = (new AttentionList())->build(self::listed(self::onAddressOf141(3500)), []);

        self::assertSame(['#141 ' . $problem], self::summaries($items));
        self::assertSame([$whatToDo], $items[0]->details);
        self::assertSame('clientsservices.php?userid=7&id=141', $items[0]->serviceUrl());
    }

    #[Test]
    public function aServiceNowOfAnotherModuleIsNotSentToTheCreateOrTerminateOfThatModule(): void
    {
        $this->service(141, 'Active', self::live('t-141'));
        $this->service(142, 'Active', self::deleted('t-142'));
        $this->service(143, 'Pending', ['attemptState' => ServiceLink::ATTEMPT_FAILED, 'lastError' => 'Refused.']);
        $this->moveToWebHosting();

        self::assertSame([], (new AttentionList())->build([self::SERVER_ID => []], []), 'Sign.net has no portal.');

        Capsule::table('tblhosting')->update(['server' => 0]);
        self::assertSame([], (new AttentionList())->build([self::SERVER_ID => []], []), 'It needs no server.');
    }

    #[Test]
    public function aNewerServiceOfAnotherModuleHasNothingToDoWithThatPortal(): void
    {
        $this->service(118, 'Active', self::live('t-118'));
        $this->moveToWebHosting();
        Capsule::table('tblhosting')->update(['orderid' => 640]);

        $items = (new AttentionList())->build(self::listed(self::label('t-118', TenantStatus::ACTIVE)), []);

        self::assertSame(['#118 WHMCS service deleted, portal still live'], self::summaries($items));
        self::assertSame(
            ['Delete the portal (tenant t-118) in your Sign.net console, link it to another service, or import it on '
                . 'the Portals tab.'],
            $items[0]->details,
        );
        self::assertNull($items[0]->serviceUrl());
    }

    #[Test]
    public function itSaysHowToKeepThePortalOfAServiceThatOnlyHadItsRegistrationDateChanged(): void
    {
        $this->service(120, 'Active', self::live('t-120', ['orderId' => 0, 'registeredOn' => '2025-03-01']));
        Capsule::table('tblhosting')->where('id', 120)->update(['regdate' => '2026-06-30']);
        $labels = self::listed(self::label('t-120', TenantStatus::ACTIVE));

        $items = (new AttentionList())->build($labels, []);
        Capsule::table('tblhosting')->where('id', 120)->update(['username' => 't-120']);

        self::assertSame(['#120 WHMCS service deleted, portal still live'], self::summaries($items));
        self::assertStringEndsWith(
            'or import it on the Portals tab. If #120 is still the same service and only its registration date was '
                . 'changed, put the tenant id in its Username and save it instead.',
            $items[0]->details[0],
        );
        self::assertSame([], (new AttentionList())->build($labels, []));
    }

    #[Test]
    public function itLooksForADeletedServicesPortalOnItsOwnServerWhereverTheNewerServiceIs(): void
    {
        $this->service(143, 'Active', self::live('t-143'));
        Capsule::table('tblhosting')->where('id', 143)->update(['orderid' => 640, 'server' => 2]);

        $listed = (new AttentionList())->build(
            self::listed(self::label('t-143', TenantStatus::ACTIVE)) + [2 => []],
            [],
        );
        $gone = (new AttentionList())->build([self::SERVER_ID => []], []);

        self::assertSame(['#143 WHMCS service deleted, portal still live'], self::summaries($listed));
        self::assertSame([], $gone, 'Its own server no longer lists it.');
    }

    #[Test]
    public function itSkipsTheComparisonsWithSignNetWhenItsListIsUnavailable(): void
    {
        $this->service(101, 'Active', self::live('t-101'));
        $this->service(109, null, self::live('t-109'));

        $items = (new AttentionList())->build([], []);

        self::assertSame(['#109 WHMCS service deleted, portal still live'], self::summaries($items));
    }

    #[Test]
    public function itLeavesHealthyAndFinishedPortalsOut(): void
    {
        $this->service(110, 'Active', self::live('t-110'));
        $this->service(111, 'Terminated', [
            'tenantId' => 't-111',
            'state' => ServiceLink::STATE_TERMINATED,
            'attemptState' => ServiceLink::ATTEMPT_FAILED,
        ]);
        $this->service(145, 'Active', [
            'state' => ServiceLink::STATE_UNLINKED,
            'domainSetup' => ['attached' => false, 'records' => []],
        ]);
        $this->service(146, 'Pending', []);

        $labels = self::listed(self::label('t-110', TenantStatus::ACTIVE));

        self::assertSame([], (new AttentionList())->build($labels, []));
    }

    #[Test]
    public function itListsSettingsNewPortalsIgnore(): void
    {
        $items = (new AttentionList())->build([], ['support_url', 'color_primary']);

        self::assertSame([
            '#- Addon setting "Portal support URL" is not valid',
            '#- Addon setting "Primary colour" is not valid',
        ], self::summaries($items));
        self::assertStringContainsString('a web address', $items[0]->details[0]);
        self::assertStringContainsString('a colour', $items[1]->details[0]);
    }

    /**
     * @param array<string, mixed> $link ServiceLink properties.
     */
    private function service(int $serviceId, ?string $whmcsStatus, array $link): void
    {
        if ($whmcsStatus !== null) {
            Capsule::table('tblhosting')->insert([
                'id' => $serviceId,
                'userid' => self::CLIENT_ID,
                'packageid' => $this->portalProduct,
                'server' => self::SERVER_ID,
                'domainstatus' => $whmcsStatus,
            ]);
        }
        (new ServiceRepository())->save((new ServiceLink($serviceId, self::SERVER_ID))->with($link + [
            'hostname' => 'portal' . $serviceId . '.acme.test',
        ]));
    }

    private function moveToWebHosting(): void
    {
        $productId = WhmcsCatalogueSchema::insertProduct('Web hosting', 'cpanel');
        // Its server is that module's too, so it is not the one the portal is on.
        Capsule::table('tblhosting')->update(['packageid' => $productId, 'server' => self::SERVER_ID + 1]);
    }

    /**
     * @param array<string, mixed> $more
     *
     * @return array<string, mixed>
     */
    private static function live(string $tenantId, array $more = []): array
    {
        return $more + ['tenantId' => $tenantId, 'state' => ServiceLink::STATE_ACTIVE];
    }

    /**
     * @return array<string, mixed>
     */
    private static function deleted(string $tenantId): array
    {
        return ['tenantId' => $tenantId, 'state' => ServiceLink::STATE_TERMINATED];
    }

    /**
     * Sign.net's list of the services' server.
     *
     * @return array<int, list<PrivateLabelSummary>>
     */
    private static function listed(PrivateLabelSummary ...$labels): array
    {
        return [self::SERVER_ID => array_values($labels)];
    }

    /**
     * A service whose provisioning call was sent $secondsAgo and never answered.
     */
    private function inDoubt(int $serviceId, ?string $whmcsStatus, int $secondsAgo): void
    {
        $sentAt = time() - $secondsAgo;
        $this->service($serviceId, $whmcsStatus, [
            'attemptState' => ServiceLink::ATTEMPT_UNKNOWN,
            'attemptAt' => $sentAt,
            'lastError' => 'Sign.net did not answer. Run Create again.',
        ]);
    }

    /**
     * A portal made $secondsAgo on the address service 141 asked for.
     */
    private static function onAddressOf141(int $secondsAgo): PrivateLabelSummary
    {
        return new PrivateLabelSummary(
            't-141',
            'portal141.acme.test',
            TenantStatus::ACTIVE,
            createdAt: (time() - $secondsAgo) * 1000,
        );
    }

    /**
     * What the dashboard says of service 139, whose product sells pkg-1, when Sign.net lists its portal so.
     *
     * @param array<string, mixed> $link What else the plugin recorded of the portal.
     *
     * @return list<AttentionItem>
     */
    private function comparePackage(
        PrivateLabelSummary $portal,
        string $whmcsStatus = 'Active',
        array $link = [],
        string $module = 'signnet',
    ): array {
        $productId = Capsule::table('tblproducts')->insertGetId([
            'servertype' => $module,
            'configoption1' => 'pkg-1',
            'configoption2' => '',
            'configoption3' => '',
        ]);
        $this->service(139, $whmcsStatus, self::live('t-139', $link));
        Capsule::table('tblhosting')->where('id', 139)->update(['packageid' => $productId]);

        return (new AttentionList())->build(self::listed($portal), []);
    }

    private static function holding(
        ?AssignedPackage $package,
        ?bool $hasPackage,
        string $status = TenantStatus::ACTIVE,
    ): PrivateLabelSummary {
        return new PrivateLabelSummary('t-139', 'a.acme.test', $status, $package, $hasPackage);
    }

    /**
     * Service 140's portal, made $days days ago, as Sign.net lists it.
     */
    private static function unconnected(
        int $days,
        string $status = TenantStatus::ACTIVE,
        ?bool $isHostVerified = false,
    ): PrivateLabelSummary {
        return new PrivateLabelSummary(
            't-140',
            'portal140.acme.test',
            $status,
            createdAt: (time() - $days * 86400) * 1000,
            isHostVerified: $isHostVerified,
        );
    }

    private static function label(string $tenantId, string $status): PrivateLabelSummary
    {
        return new PrivateLabelSummary($tenantId, $tenantId . '.acme.test', $status);
    }

    /**
     * @param list<AttentionItem> $items
     *
     * @return list<string>
     */
    private static function summaries(array $items): array
    {
        return array_map(
            static fn (AttentionItem $item): string => '#' . ($item->serviceId ?? '-') . ' ' . $item->problem,
            $items,
        );
    }
}
