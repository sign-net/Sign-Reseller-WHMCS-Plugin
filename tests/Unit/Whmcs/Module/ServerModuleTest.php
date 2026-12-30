<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsCatalogueSchema;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Tests\Support\WhmcsSchema;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\Admin\Dashboard\AttentionItem;
use SignNet\Whmcs\Admin\Dashboard\AttentionList;
use SignNet\Whmcs\Db\Cache;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Provisioning\HostnameClaims;
use SignNet\Whmcs\Provisioning\PortalDeletion;
use SignNet\Whmcs\Support\Settings;
use WHMCS\Database\Capsule;

/**
 * The module as WHMCS drives it: through its signnet_* functions.
 */
final class ServerModuleTest extends ModuleTestCase
{
    /** A portal nobody has suspended. */
    private const ACTIVE = [
        'status' => 'Active',
        'suspendedAt' => null,
        'suspendedBy' => null,
        'suspendReason' => null,
    ];

    private ServiceRepository $links;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../modules/servers/signnet/signnet.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->usageWasJustRead();
        $this->links = new ServiceRepository();
    }

    #[Test]
    public function itDeclaresItsSettingsInTheOrderWhmcsStoresThem(): void
    {
        self::assertSame('Sign.net Private Label', signnet_MetaData()['DisplayName']);
        self::assertSame(
            [
                'Sign.net package',
                'Orders over the allowance',
                'Automated termination',
                'Usage',
                'People on the portal',
                'Colours and logos',
            ],
            array_keys(signnet_ConfigOptions()),
        );
        self::assertSame('signnet_PackageLoader', signnet_ConfigOptions()['Sign.net package']['Loader']);
        self::assertContains('approveOverAllowance', signnet_AdminCustomButtonArray());
        self::assertSame('allowDeletion', signnet_AdminCustomButtonArray()['Allow deletion']);
        self::assertSame(['Check DNS again' => 'checkDomain'], signnet_ClientAreaAllowedFunctions());
    }

    #[Test]
    public function testConnectionPassesWithAKeyThatCanDoEverything(): void
    {
        $this->queueToken();
        $this->transport->queueData(R::quota());

        self::assertSame(['success' => true, 'error' => ''], signnet_TestConnection($this->params()));
        self::assertSame([...self::FIRST_CALLS, R::QUOTA_CALL], $this->calls());
    }

    #[Test]
    public function testConnectionNamesTheScopesAKeyLacksBeforeCallingTheConsole(): void
    {
        $this->transport->queueJson(200, [
            'access_token' => self::ACCESS_TOKEN,
            'token_type' => 'Bearer',
            'expires_in' => 3600,
            'scope' => 'reseller:provision reseller:packages',
        ]);

        $result = signnet_TestConnection($this->params());

        self::assertSame([
            'success' => false,
            'error' => 'The API key lacks reseller:read. Create a key with reseller:read, reseller:provision and '
                . 'reseller:packages.',
        ], $result);
        self::assertSame([R::TOKEN_CALL], $this->calls());
    }

    #[Test]
    public function testConnectionSaysWhenTheResellerHasNoPlan(): void
    {
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::quotaWithoutPlan());

        $result = signnet_TestConnection($this->params());

        self::assertFalse($result['success']);
        self::assertStringContainsString('not put your reseller account on a plan', $result['error']);
    }

    #[Test]
    public function testConnectionExplainsARefusedKey(): void
    {
        $this->transport->queueJson(401, R::tokenError('invalid_client'));

        $result = signnet_TestConnection($this->params());

        self::assertFalse($result['success']);
        self::assertStringContainsString('Sign.net refused the API key', $result['error']);
    }

    #[Test]
    public function testConnectionAsksAboutARefusedKeyOnlyOnceInFiveMinutes(): void
    {
        $this->transport->queueJson(401, R::tokenError('invalid_client'));
        signnet_TestConnection($this->params());

        $again = signnet_TestConnection($this->params());

        self::assertFalse($again['success']);
        self::assertStringStartsWith('Token minting for this Sign.net API key is paused until ', $again['error']);
        self::assertStringEndsWith('A corrected key or hostname is tried straight away.', $again['error']);
        self::assertSame([R::TOKEN_CALL], $this->calls());
    }

    #[Test]
    public function testConnectionTriesACorrectedHostnameStraightAway(): void
    {
        $this->transport->queueJson(401, R::tokenError('invalid_client'));
        signnet_TestConnection($this->params(['serverhostname' => 'wrong-host.sign.test']));
        $this->queueToken();
        $this->transport->queueData(R::quota());

        self::assertSame(['success' => true, 'error' => ''], signnet_TestConnection($this->params()));
    }

    #[Test]
    public function createAccountProvisionsThroughTheEntryFunction(): void
    {
        $this->insertService();
        $this->queueToken();
        $this->transport->queueData(R::quota());
        $this->transport->queueData(R::package());
        $this->transport->queueData(R::provisioned(R::assigned()));

        self::assertSame('success', signnet_CreateAccount($this->params()));
        $link = $this->links->find(self::SERVICE_ID);
        self::assertSame([R::TENANT_ID, self::ORDER_ID], [$link?->tenantId, $link?->orderId]);
        self::assertNoSecretsLogged();
    }

    #[Test]
    public function aServiceMadeWithoutAnOrderStillManagesItsPortal(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active', 0);
        $this->linkPortal();
        $this->queueToken();
        $this->transport->queueData(R::label());

        self::assertSame('success', signnet_refresh($this->params()));
        self::assertSame(0, $this->links->find(self::SERVICE_ID)?->orderId);
    }

    #[Test]
    public function createAccountKeepsATenantIdNotInSignNetsFormOffTheServiceAndMakesNoSecondPortal(): void
    {
        $this->insertService();
        $this->queueToken();
        $this->transport->queueData(R::quota());
        $this->transport->queueData(R::package());
        $this->transport->queueData(['tenantId' => strtoupper(R::TENANT_ID)] + R::provisioned(R::assigned()));
        $refusal = 'Sign.net gave this portal a tenant id or address that is not valid, so the service\'s Username '
            . 'and Domain were left as they were. Contact Sign.net.';

        $first = signnet_CreateAccount($this->params());
        $retried = signnet_CreateAccount($this->params());

        self::assertSame([$refusal, $refusal], [$first, $retried]);
        self::assertSame(1, count(array_keys($this->calls(), R::PROVISION_CALL, true)));
        self::assertSame(['', ''], [
            Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->value('username'),
            Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->value('domain'),
        ]);
    }

    #[Test]
    public function aServerRecordWithoutAKeyIsReportedNotThrown(): void
    {
        $result = signnet_CreateAccount($this->params(['serverpassword' => '']));

        self::assertStringContainsString('Password field', $result);
        self::assertSame('CreateAccount', WhmcsFake::$moduleCalls[0]['action']);
    }

    #[Test]
    public function theModuleLogDoesNotQuoteWhatTheDatabaseRefusedToSave(): void
    {
        $this->insertService();
        Schema::ensure();
        Capsule::connection()->statement(sprintf(
            "CREATE TRIGGER full BEFORE INSERT ON %s BEGIN SELECT RAISE(ABORT, 'Disk full'); END",
            Schema::SERVICES,
        ));
        $this->queueToken();
        $this->transport->queueData(R::quota());
        $this->transport->queueData(R::package());

        $result = signnet_CreateAccount($this->params());

        self::assertStringContainsString('Disk full', $result);
        self::assertStringContainsString('Disk full', WhmcsFake::moduleLogText());
        self::assertStringNotContainsString('ada@acme.test', $result . WhmcsFake::moduleLogText());
    }

    #[Test]
    public function theAdminTabShowsTheUnprovisionedState(): void
    {
        $this->insertService();

        $fields = signnet_AdminServicesTabFields($this->params());

        self::assertSame(['Sign.net portal' => 'Not provisioned yet.'], $fields);
    }

    #[Test]
    public function theAdminTabSaysWhenSignNetSuspendedThePortalBeforeWhoCanLiftIt(): void
    {
        $this->insertService(self::SERVICE_ID, 'Suspended');
        $this->linkPortal();
        $this->queueToken();
        $this->transport->queueData(R::label([
            'suspendedBy' => 'Platform',
            'suspendedAt' => 1_772_625_600_000, // 2026-03-04 12:00 UTC
            'suspendReason' => 'Abuse report',
        ]));

        $fields = signnet_AdminServicesTabFields($this->params());

        self::assertStringEndsWith(
            'by Sign.net since 2026-03-04, and only Sign.net can lift it. Reason: Abuse report',
            $fields['Portal status'],
        );
    }

    #[Test]
    public function theAdminTabShowsWhatSignNetSaysAboutThePortal(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
        $this->queueToken();
        $this->transport->queueData(R::label());

        $fields = signnet_AdminServicesTabFields($this->params());

        self::assertStringContainsString('https://sign.acme.test', $fields['Sign.net portal']);
        self::assertStringContainsString('Suspended', $fields['Portal status']);
        self::assertStringContainsString('by you', $fields['Portal status']);
        self::assertStringContainsString('Reason: Unpaid invoice', $fields['Portal status']);
        self::assertStringStartsWith('Ann Lee &lt;owner@acme.test&gt;', $fields['Owner']);
        self::assertStringContainsString('Starter (STARTER)', $fields['Package']);
        self::assertStringContainsString('SEATS5 × 2', $fields['Package']);
        self::assertStringContainsString(
            'Allocated: Documents 500 · Seats 20 · Templates 25 · Notarisations from your allowance',
            $fields['Package'],
        );
        self::assertStringContainsString('DNS pending', $fields['Domain']);
        self::assertStringContainsString('cname.vercel-dns.com', $fields['Domain']);
        self::assertStringContainsString(
            'WHMCS shows this service Active, but the portal is suspended.',
            $fields['Needs attention'],
        );
    }

    #[Test]
    public function theAdminTabSaysWhatAPortalWithoutAPackageCannotDo(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
        $this->queueToken();
        $this->transport->queueData(R::label(['assignment' => null]));

        $fields = signnet_AdminServicesTabFields($this->params());

        self::assertSame(
            '<span class="label label-danger">None</span> The portal holds no package. Its people cannot make '
                . 'templates until it has one, and what else they use comes straight from your allowance.',
            $fields['Package'],
        );
    }

    #[Test]
    #[DataProvider('statusesThatDoNotFitALivePortal')]
    public function theAdminTabSaysWhenAServicesStatusDoesNotFitItsLivePortal(string $status, string $text): void
    {
        $this->insertService(self::SERVICE_ID, $status);
        $this->linkPortal();
        $this->queueToken();
        $this->transport->queueData(R::label(self::ACTIVE));

        $fields = signnet_AdminServicesTabFields($this->params());

        self::assertStringContainsString($text, $fields['Needs attention']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function statusesThatDoNotFitALivePortal(): iterable
    {
        yield 'not activated' => [
            'Pending',
            'WHMCS shows this service Pending, but the portal is live. Run Create: the portal then gets the package '
                . 'the service sells, and WHMCS activates the service and sends the client its welcome email.',
        ];
        yield 'ended' => ['Fraud', 'WHMCS shows this service Fraud, but the portal still exists.'];
        yield 'paid in full' => [
            'Completed',
            'WHMCS shows this service Completed, so it will not invoice the client for it again, but the portal '
                . 'still exists and you are still billed for its package.',
        ];
    }

    #[Test]
    public function theAdminTabLeavesAPendingServiceWhosePlanIsHeldToItsApproval(): void
    {
        $this->insertService();
        $this->linkPortal();
        $link = $this->links->find(self::SERVICE_ID);
        self::assertNotNull($link);
        $this->links->save($link->with(['packageState' => ServiceLink::PACKAGE_HELD, 'lastError' => 'Held: …']));
        $this->queueToken();
        $this->transport->queueData(R::label(self::ACTIVE));

        $fields = signnet_AdminServicesTabFields($this->params());

        self::assertSame('Held: …', strip_tags($fields['Needs attention']));
    }

    #[Test]
    #[DataProvider('commandsThatLookForThePortal')]
    public function theAdminTabSaysHowToFindThePortalOfAnUnansweredCall(string $whmcsStatus, string $attention): void
    {
        $this->insertService(self::SERVICE_ID, $whmcsStatus);
        $this->links->save(new ServiceLink(
            self::SERVICE_ID,
            $this->serverId,
            hostname: 'sign.acme.test',
            attemptState: ServiceLink::ATTEMPT_UNKNOWN,
            attemptAt: time(),
            lastError: 'Running Create again is safe.',
        ));

        $fields = signnet_AdminServicesTabFields($this->params());

        self::assertSame($attention, strip_tags(str_replace('<br>', ' ', $fields['Needs attention'])));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function commandsThatLookForThePortal(): iterable
    {
        yield 'an order going ahead' => ['Pending', 'A provisioning call was never answered, so a portal may exist. '
            . 'Run Create to find and link it. Running Create again is safe.'];
        yield 'an ended one' => ['Cancelled', 'A provisioning call was never answered, so a portal may exist. Run '
            . 'Terminate to look for it: Create would make one if there is none.'];
    }

    /**
     * @param array<string, mixed> $order
     */
    #[Test]
    #[DataProvider('ordersWithoutAPortal')]
    public function anOrderNeedsAttentionUntilWhmcsEndsItsService(array $order): void
    {
        $this->insertService(self::SERVICE_ID, 'Pending');
        $this->links->save((new ServiceLink(
            self::SERVICE_ID,
            $this->serverId,
            hostname: 'sign.acme.test',
            lastError: 'Why there is no portal.',
        ))->with($order));

        $pending = signnet_AdminServicesTabFields($this->params());
        Capsule::table('tblhosting')->update(['domainstatus' => 'Cancelled']);
        $cancelled = signnet_AdminServicesTabFields($this->params());

        self::assertStringContainsString('Why there is no portal.', $pending['Needs attention'] ?? '');
        self::assertArrayNotHasKey('Needs attention', $cancelled);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function ordersWithoutAPortal(): iterable
    {
        yield 'held over the allowance' => [['packageState' => ServiceLink::PACKAGE_HELD]];
        yield 'refused by Sign.net' => [['attemptState' => ServiceLink::ATTEMPT_FAILED]];
        yield 'refused before Sign.net was asked' => [[]];
    }

    #[Test]
    public function aDeletedPortalIsShownWithoutAskingSignNet(): void
    {
        $this->insertService(self::SERVICE_ID, 'Terminated');
        $this->linkPortal(ServiceLink::STATE_TERMINATED);

        $fields = signnet_AdminServicesTabFields($this->params());
        $view = signnet_ClientArea($this->params())['templateVariables']['signnet'];

        self::assertStringContainsString('Deleted', $fields['Portal status']);
        self::assertSame('deleted', $view['state']);
        self::assertSame([], $this->calls());
        self::assertSame(PortalDeletion::MESSAGE, signnet_refresh($this->params()));
        self::assertArrayNotHasKey('Needs attention', $fields);
    }

    #[Test]
    public function aPortalDeletedOutsideWhmcsIsSaidToBeGone(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
        $this->queueToken();
        $this->transport->queueError(404, 'account_gone');

        $fields = signnet_AdminServicesTabFields($this->params());

        self::assertStringContainsString('The portal was deleted.', $fields['Portal status']);
        self::assertStringContainsString(
            'WHMCS shows this service Active, but its portal was deleted. Run Create to give the service a new one, or '
                . 'Terminate to end it.',
            $fields['Needs attention'],
        );
        self::assertSame(ServiceLink::STATE_TERMINATED, $this->links->find(self::SERVICE_ID)?->state);
    }

    #[Test]
    public function aKeyThatCannotReadPortalsIsToldSo(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
        $this->queueToken();
        $this->transport->queueError(403, 'insufficient_scope');

        $fields = signnet_AdminServicesTabFields($this->params());

        self::assertStringContainsString('lacks a scope', $fields['Portal status']);
        self::assertSame([...self::FIRST_CALLS, 'GET ' . R::LABEL], $this->calls());
    }

    #[Test]
    public function theAdminTabReadsSignNetAtMostOnceAMinute(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
        $this->queueToken();
        $this->transport->queueData(R::label());

        signnet_AdminServicesTabFields($this->params());
        signnet_AdminServicesTabFields($this->params());

        self::assertSame([...self::FIRST_CALLS, 'GET ' . R::LABEL], $this->calls());
    }

    #[Test]
    public function aSuspendForgetsTheCachedPortal(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
        Cache::put($this->portalCacheKey(), R::label(), 60);
        $this->queueToken();
        $this->transport->queueData(R::label());

        self::assertSame('success', signnet_SuspendAccount($this->params()));
        self::assertNull(Cache::get($this->portalCacheKey()));
    }

    #[Test]
    public function refreshRecordsASuspensionWhmcsDidNotMakeUntilItIsLifted(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
        $this->queueToken();
        $this->transport->queueData(R::label());
        $this->transport->queueData(R::label(self::ACTIVE));

        $whileSuspended = signnet_refresh($this->params());
        $suspended = $this->links->find(self::SERVICE_ID);
        $onceLifted = signnet_refresh($this->params());
        $lifted = $this->links->find(self::SERVICE_ID);

        self::assertSame(['success', 'success'], [$whileSuspended, $onceLifted]);
        self::assertSame(ServiceLink::STATE_SUSPENDED, $suspended?->state);
        self::assertNotNull($suspended->suspendedOutsideAt);
        self::assertSame(ServiceLink::STATE_ACTIVE, $lifted?->state);
        self::assertNull($lifted->suspendedOutsideAt);
    }

    #[Test]
    public function refreshKeepsTheSuspensionWhmcsMadeAsWhmcss(): void
    {
        $this->insertService(self::SERVICE_ID, 'Suspended');
        $this->linkPortal(ServiceLink::STATE_SUSPENDED);
        $this->holdWhmcsSuspensionSince(ApiFixtures::CREATED_AT + 1000);
        $this->queueToken();
        $this->transport->queueData(R::label());

        self::assertSame('success', signnet_refresh($this->params()));
        self::assertNull($this->links->find(self::SERVICE_ID)?->suspendedOutsideAt);
    }

    #[Test]
    public function refreshRecordsASuspensionThatTookThePlaceOfWhmcssAsMadeOutsideWhmcs(): void
    {
        $this->insertService(self::SERVICE_ID, 'Suspended');
        $this->linkPortal(ServiceLink::STATE_SUSPENDED);
        $this->holdWhmcsSuspensionSince(ApiFixtures::CREATED_AT + 1000);
        $this->queueToken();
        $this->transport->queueData(R::label(['suspendedAt' => ApiFixtures::CREATED_AT + 9000]));

        self::assertSame('success', signnet_refresh($this->params()));
        $link = $this->links->find(self::SERVICE_ID);
        self::assertNotNull($link?->suspendedOutsideAt, 'The console lifted WHMCS\'s and suspended again.');
        $problems = array_map(
            static fn (AttentionItem $item): string => $item->problem,
            (new AttentionList())->build([], []),
        );
        self::assertSame(['Suspended outside WHMCS'], $problems);
    }

    #[Test]
    public function refreshTellsAnEarlierVersionsSuspensionByWhmcssReason(): void
    {
        $this->insertService(self::SERVICE_ID, 'Suspended');
        $this->linkPortal(ServiceLink::STATE_SUSPENDED);
        $this->queueToken();
        $this->transport->queueData(R::label(['suspendReason' => 'Overdue on Payment']));
        $this->transport->queueData(R::label(['suspendReason' => 'Abuse']));

        Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->update(['suspendreason' => 'Overdue on Payment']);
        signnet_refresh($this->params());
        $whmcss = $this->links->find(self::SERVICE_ID);
        $this->linkPortal(ServiceLink::STATE_SUSPENDED);
        signnet_refresh($this->params());

        self::assertSame(
            [null, ApiFixtures::CREATED_AT + 1000],
            [$whmcss?->suspendedOutsideAt, $whmcss?->whmcsSuspendedAt],
            'Its start is recorded once it is known to be WHMCS\'s.',
        );
        self::assertNotNull($this->links->find(self::SERVICE_ID)?->suspendedOutsideAt);
    }

    #[Test]
    public function whmcssAutomaticUnsuspensionLeavesASuspensionMadeOutsideWhmcs(): void
    {
        $this->insertService(self::SERVICE_ID, 'Suspended');
        $this->linkPortal(ServiceLink::STATE_SUSPENDED);
        $link = $this->links->find(self::SERVICE_ID);
        self::assertNotNull($link);
        $this->links->save($link->with(['suspendedOutsideAt' => 1_900_000_000]));
        $this->queueToken();
        $this->transport->queueData(R::label());

        $result = signnet_UnsuspendAccount($this->params());

        self::assertStringStartsWith('Not unsuspended: the portal was suspended outside WHMCS', $result);
        self::assertSame([...self::FIRST_CALLS, 'GET ' . R::LABEL], $this->calls(), 'It is read, never lifted.');
    }

    /**
     * Records on service 101's link that WHMCS's own suspension began at $startedAt (milliseconds).
     */
    private function holdWhmcsSuspensionSince(int $startedAt): void
    {
        $link = $this->links->find(self::SERVICE_ID);
        self::assertNotNull($link);
        $this->links->save($link->withWhmcsSuspension($startedAt));
    }

    #[Test]
    public function theClientAreaShowsTheRecordsStillToCreate(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
        $this->queueToken();
        $this->transport->queueData(R::label(self::ACTIVE));

        $area = signnet_ClientArea($this->params());

        self::assertSame('templates/overview.tpl', $area['tabOverviewModuleOutputTemplate']);
        $view = $area['templateVariables']['signnet'];
        self::assertSame('dns_pending', $view['state']);
        self::assertFalse($view['showLinks']);
        self::assertSame(
            [['type' => 'CNAME', 'name' => 'sign.acme.test', 'value' => 'cname.vercel-dns.com']],
            $view['dnsRecords'],
        );
        self::assertSame(WhmcsFake::TOKEN, $view['csrfToken']);
        self::assertSame(
            'clientarea.php?action=productdetails&id=101&modop=custom&a=checkDomain',
            $view['checkAgainUrl'],
        );
    }

    #[Test]
    public function theClientAreaLinksToALivePortal(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
        $domain = ['attached' => true, 'verified' => true, 'records' => [], 'note' => null];
        $this->queueToken();
        $this->transport->queueData(R::label(['domainSetup' => $domain] + self::ACTIVE));

        $view = signnet_ClientArea($this->params())['templateVariables']['signnet'];

        self::assertSame('active', $view['state']);
        self::assertTrue($view['showLinks']);
        self::assertSame('https://sign.acme.test', $view['portalUrl']);
        self::assertSame('https://sign.acme.test/organisation', $view['organisationUrl']);
        self::assertSame('Starter', $view['packageName']);
    }

    #[Test]
    public function theClientAreaListsWhatThePackageGivesAsTheAdminPagesNameIt(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
        $this->queueToken();
        $this->transport->queueData(R::label(self::ACTIVE));

        $view = signnet_ClientArea($this->params())['templateVariables']['signnet'];

        self::assertSame([
            ['item' => 'Documents', 'quantity' => 500, 'text' => 'Documents: 500'],
            ['item' => 'Seats', 'quantity' => 20, 'text' => 'Seats: 20'],
            ['item' => 'Templates', 'quantity' => 25, 'text' => 'Templates: 25'],
        ], $view['allocated'], 'No notarisations means the reseller\'s pool, not a limit of none.');
    }

    #[Test]
    public function theClientAreaListsTheNotarisationsAPackageGives(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
        $assignment = ApiFixtures::assignment();
        $assignment['allocated'] = ['documents' => 500, 'seats' => 20, 'templates' => 25, 'notarizations' => 40];
        $this->queueToken();
        $this->transport->queueData(R::label(['assignment' => $assignment] + self::ACTIVE));

        $view = signnet_ClientArea($this->params())['templateVariables']['signnet'];

        self::assertContains('Notarisations: 40', array_column($view['allocated'], 'text'));
    }

    #[Test]
    public function theClientAreaReadsAgainAPortalCachedInAnEarlierFormat(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
        Cache::put($this->portalCacheKey(), ['tenant_id' => R::TENANT_ID, 'status' => 'active'], 60);
        $this->queueToken();
        $this->transport->queueData(R::label(self::ACTIVE));

        $view = signnet_ClientArea($this->params())['templateVariables']['signnet'];

        self::assertSame('dns_pending', $view['state']);
        self::assertSame([...self::FIRST_CALLS, 'GET ' . R::LABEL], $this->calls());
    }

    #[Test]
    public function theClientAreaSaysAPendingPortalIsBeingSetUp(): void
    {
        $this->insertService();

        $view = signnet_ClientArea($this->params())['templateVariables']['signnet'];

        self::assertSame('setting_up', $view['state']);
        self::assertSame([], $this->calls());
    }

    #[Test]
    public function checkAgainAttachesAHostnameThatIsNotServedYetOnceAMinute(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
        $unattached = ['attached' => false, 'verified' => false, 'records' => [], 'note' => 'Not attached yet.'];
        $this->queueToken();
        $this->transport->queueData(R::label(['domainSetup' => $unattached]));
        $this->transport->queueData(['domainSetup' => ['attached' => true] + $unattached]);

        self::assertSame('success', signnet_checkDomain($this->params()));
        self::assertSame(
            [...self::FIRST_CALLS, 'GET ' . R::LABEL, 'POST ' . R::LABEL . '/domain/attach'],
            $this->calls(),
        );
        self::assertTrue($this->links->find(self::SERVICE_ID)?->domainSetup['attached'] ?? false);
        $calls = $this->calls();

        self::assertSame('You can check again in a minute.', signnet_checkDomain($this->params()));
        self::assertSame($calls, $this->calls(), 'No call within the minute.');
    }

    #[Test]
    public function linkExistingPortalFindsItByTheTenantIdInUsername(): void
    {
        $this->insertService();
        $this->queueToken();
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::label());

        self::assertSame('success', signnet_linkPortal($this->params(['username' => R::TENANT_ID])));

        $link = $this->links->find(self::SERVICE_ID);
        self::assertNotNull($link);
        self::assertSame(R::TENANT_ID, $link->tenantId);
        self::assertSame('sign.acme.test', $link->hostname);
        self::assertContains(
            'Sign.net: service #101 linked to the existing portal sign.acme.test, owned by owner@acme.test.',
            WhmcsFake::activityMessages(),
            'A portal made elsewhere may belong to someone other than the client.',
        );
    }

    #[Test]
    public function linkExistingPortalFindsItByTheHostnameInDomain(): void
    {
        $this->insertService();
        $this->queueToken();
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::label());

        self::assertSame('success', signnet_linkPortal($this->params(['domain' => 'Sign.Acme.test'])));
        self::assertSame(R::TENANT_ID, $this->links->find(self::SERVICE_ID)?->tenantId);
    }

    #[Test]
    public function linkingASuspendedPortalRecordsASuspensionWhmcsDidNotMake(): void
    {
        $this->insertService();
        $this->queueToken();
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test'], 'Suspended'));
        $this->transport->queueData(R::label());

        self::assertSame('success', signnet_linkPortal($this->params(['username' => R::TENANT_ID])));

        $link = $this->links->find(self::SERVICE_ID);
        self::assertSame(ServiceLink::STATE_SUSPENDED, $link?->state);
        self::assertNotNull($link->suspendedOutsideAt);
    }

    #[Test]
    public function linkExistingPortalSaysWhenThePortalHasNoOwner(): void
    {
        $this->insertService();
        $this->queueToken();
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::label(['owner' => null]));

        self::assertSame('success', signnet_linkPortal($this->params(['username' => R::TENANT_ID])));
        self::assertContains(
            'Sign.net: service #101 linked to the existing portal sign.acme.test, which has no owner account.',
            WhmcsFake::activityMessages(),
        );
    }

    #[Test]
    public function linkExistingPortalChangesNothingWhenThePortalCannotBeRead(): void
    {
        $this->insertService();
        $this->queueToken();
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueError(500, 'internal_server_error');

        $result = signnet_linkPortal($this->params(['username' => R::TENANT_ID]));

        self::assertStringStartsWith('Sign.net could not complete the request (HTTP 500).', $result);
        self::assertNull($this->links->find(self::SERVICE_ID));
    }

    #[Test]
    public function linkExistingPortalLeavesTheServiceAloneWhenSignNetGivesAnAddressThatIsNotValid(): void
    {
        $this->insertService();
        $this->queueToken();
        $this->transport->queueData(R::labels([R::TENANT_ID => '<b>sign.acme.test</b>']));
        $this->transport->queueData(R::label());

        self::assertSame(
            'Sign.net gave this portal a tenant id or address that is not valid, so the service\'s Username and '
            . 'Domain were left as they were. Contact Sign.net.',
            signnet_linkPortal($this->params(['username' => R::TENANT_ID])),
        );
        self::assertNull($this->links->find(self::SERVICE_ID), 'The service manages no portal.');
        self::assertSame(['', ''], [
            Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->value('username'),
            Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->value('domain'),
        ]);
        self::assertSame([], WhmcsFake::activityMessages());
    }

    #[Test]
    #[TestWith([ServiceLink::STATE_ACTIVE])]
    #[TestWith([ServiceLink::STATE_TERMINATED])]
    public function linkExistingPortalRefusesOneAnotherServiceHolds(string $state): void
    {
        $this->insertService();
        $this->insertService(202, 'Active');
        $this->links->save(new ServiceLink(202, $this->serverId, R::TENANT_ID, 'sign.acme.test', state: $state));
        $this->queueToken();
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));

        self::assertSame(
            'That portal is linked to service #202.',
            signnet_linkPortal($this->params(['username' => R::TENANT_ID])),
        );
    }

    #[Test]
    public function linkExistingPortalTakesOneOverFromADeletedService(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->links->save(new ServiceLink(
            202,
            $this->serverId,
            R::TENANT_ID,
            'sign.acme.test',
            state: ServiceLink::STATE_ACTIVE,
            lastError: 'WHMCS service #202 was deleted, …',
        ));
        $this->queueToken();
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::label(['primaryHost' => 'sign.acme.test']));

        self::assertSame('success', signnet_linkPortal($this->params(['username' => R::TENANT_ID])));

        self::assertSame(self::SERVICE_ID, $this->links->findByTenant(R::TENANT_ID)?->serviceId);
        $deleted = $this->links->find(202);
        self::assertSame(
            [null, ServiceLink::STATE_UNLINKED, null],
            [$deleted?->tenantId, $deleted?->state, $deleted?->lastError],
        );
    }

    /**
     * @param array<string, mixed> $link What service 202 recorded of the portal.
     */
    #[Test]
    #[DataProvider('formerHolders')]
    public function anAddressGoesWithItsPortalToTheServiceThatLinksIt(
        array $link,
        ?string $status,
        bool $isConnected,
    ): void {
        $this->insertService(self::SERVICE_ID, 'Active');
        if ($status !== null) {
            $this->insertService(202, $status);
        }
        $this->links->save((new ServiceLink(202, $this->serverId, hostname: 'sign.acme.test'))->with($link));
        $domainSetup = ['verified' => $isConnected] + ApiFixtures::domainSetup();
        $this->queueToken();
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::label(['primaryHost' => 'sign.acme.test', 'domainSetup' => $domainSetup]));
        self::assertSame('success', signnet_linkPortal($this->params(['username' => R::TENANT_ID])));
        $linked = $this->links->find(self::SERVICE_ID);
        self::assertNotNull($linked);
        $claims = new HostnameClaims($this->links);
        self::assertTrue($claims->isTaken('sign.acme.test'));

        $this->links->saveDeletion($linked);

        self::assertSame($isConnected, $claims->isTaken('sign.acme.test'), 'Sign.net keeps only a connected one.');
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string|null, bool}>
     */
    public static function formerHolders(): iterable
    {
        yield 'a deleted service that still had it' => [
            ['tenantId' => R::TENANT_ID, 'state' => ServiceLink::STATE_ACTIVE], null, false,
        ];
        yield 'a service it was unlinked from' => [['state' => ServiceLink::STATE_UNLINKED], 'Active', false];
        yield 'one whose domain was connected' => [['state' => ServiceLink::STATE_UNLINKED], 'Active', true];
    }

    #[Test]
    public function aPortalStaysWithItsDeletedServiceWhenItsNewLinkCannotBeSaved(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->links->save(
            new ServiceLink(202, $this->serverId, R::TENANT_ID, 'sign.acme.test', state: ServiceLink::STATE_ACTIVE),
        );
        $this->queueToken();
        $this->transport->queueData(R::labels([R::TENANT_ID => 'sign.acme.test']));
        $this->transport->queueData(R::label(['primaryHost' => 'sign.acme.test']));
        Capsule::connection()->unprepared(sprintf(
            "CREATE TRIGGER refuse BEFORE INSERT ON %s BEGIN SELECT RAISE(ABORT, 'refused'); END",
            Schema::SERVICES,
        ));

        self::assertNotSame('success', signnet_linkPortal($this->params(['username' => R::TENANT_ID])));

        self::assertSame(202, $this->links->findByTenant(R::TENANT_ID)?->serviceId);
    }

    #[Test]
    public function theServicePageLeadsToWhatTheAddonManagesOfThePortal(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
        $this->queueToken();
        $this->transport->queueData(R::label());

        self::assertArrayNotHasKey(
            'Manage the portal',
            signnet_AdminServicesTabFields($this->params()),
            'The addon was never activated.',
        );

        WhmcsSchema::setAddonSettings(['access' => '1']);
        $html = signnet_AdminServicesTabFields($this->params())['Manage the portal'];

        $page = 'href="addonmodules.php?module=signnet_reseller&amp;page=portals&amp;action=%s&amp;service=101"';
        self::assertStringContainsString(sprintf($page, 'people'), $html);
        self::assertStringContainsString(sprintf($page, 'branding'), $html);

        $this->links->save(new ServiceLink(self::SERVICE_ID, $this->serverId, state: ServiceLink::STATE_UNLINKED));
        self::assertArrayNotHasKey('Manage the portal', signnet_AdminServicesTabFields($this->params()));
    }

    #[Test]
    public function unsuspendLeavesAConsoleSuspensionUnlessItIsRunFromTheServicePage(): void
    {
        $this->insertService(self::SERVICE_ID, 'Suspended');
        $this->linkPortal();
        $this->queueToken();
        $this->transport->queueData(R::label(['status' => 'Suspended', 'suspendedBy' => 'Reseller']));

        $result = signnet_UnsuspendAccount($this->params());

        self::assertStringStartsWith('Not unsuspended: the portal was suspended outside WHMCS', $result);
        self::assertSame([...self::FIRST_CALLS, 'GET ' . R::LABEL], $this->calls());
    }

    #[Test]
    public function unlinkLeavesThePortalAlone(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();

        self::assertSame('success', signnet_unlinkPortal($this->params()));

        $link = $this->links->find(self::SERVICE_ID);
        self::assertNull($link?->tenantId);
        self::assertSame(ServiceLink::STATE_UNLINKED, $link?->state);
        self::assertSame([], $this->calls());
    }

    /**
     * @param array<string, mixed> $server
     */
    #[Test]
    #[DataProvider('unusableServers')]
    public function unlinkNeedsNoUsableServer(array $server): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();

        self::assertSame('success', signnet_unlinkPortal($this->params($server)));

        self::assertSame(ServiceLink::STATE_UNLINKED, $this->links->find(self::SERVICE_ID)?->state);
    }

    /**
     * @param array<string, mixed> $server
     */
    #[Test]
    #[DataProvider('unusableServers')]
    public function onlyAServiceWithAPortalNeedsAUsableServerToEnd(array $server): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
        $params = $this->params($server + ['configoption3' => 'always']);

        $withPortal = signnet_TerminateAccount($params);
        signnet_unlinkPortal($params);

        self::assertNotSame('success', $withPortal, 'The portal is still there.');
        self::assertSame('success', signnet_TerminateAccount($params));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function unusableServers(): iterable
    {
        yield 'its key was cleared' => [['serverpassword' => '']];
        yield 'its record was deleted' => [['serverid' => 0, 'serverhostname' => '', 'serverpassword' => '']];
        yield 'its connection is not secure' => [['serversecure' => false]];
    }

    #[Test]
    public function approvingAPendingServicesChangeRunsCreateToo(): void
    {
        $this->insertService();
        $this->linkPortal();
        WhmcsFake::$apiHandlers['ModuleCreate'] = static fn (array $values): array => [
            'result' => 'error',
            'message' => 'Held: this goes past your Sign.net allowance.',
        ];

        self::assertSame(
            'Held: this goes past your Sign.net allowance.',
            signnet_approveOverAllowance($this->params()),
            'WHMCS activates the service only when its own Create succeeds, and says why it did not.',
        );
        self::assertCount(1, WhmcsFake::$apiCalls);
    }

    #[Test]
    public function approvingAHeldOrderRunsCreateThroughWhmcs(): void
    {
        $this->insertService();
        $this->links->save(new ServiceLink(
            self::SERVICE_ID,
            $this->serverId,
            hostname: 'sign.acme.test',
            packageState: ServiceLink::PACKAGE_HELD,
        ));
        WhmcsFake::$apiHandlers['ModuleCreate'] = static fn (array $values): array => ['result' => 'success'];

        self::assertSame('success', signnet_approveOverAllowance($this->params()));
        self::assertSame(
            [['command' => 'ModuleCreate', 'values' => ['serviceid' => self::SERVICE_ID]]],
            WhmcsFake::$apiCalls,
        );
        self::assertNotNull($this->links->find(self::SERVICE_ID)?->approvedAt);
    }

    #[Test]
    public function thePackageLoaderListsActivePackagesFromTheDefaultServer(): void
    {
        WhmcsCatalogueSchema::insertProduct('Web hosting', 'cpanel', ['configoption1' => 'pkg-2']);
        $this->queueToken();
        $this->transport->queueData(R::packageList([
            ['id' => 'pkg-1', 'code' => 'STARTER', 'name' => 'Starter', 'isActive' => true]
                + ApiFixtures::packageSummary(),
            ['id' => 'pkg-2', 'code' => 'OLD', 'name' => 'Old', 'isActive' => false] + ApiFixtures::packageSummary(),
        ]));

        $options = signnet_PackageLoader(['serverhostname' => '']);

        self::assertSame(['pkg-1' => 'Starter (STARTER)'], $options);
        self::assertSame(
            'https://' . self::API_HOST . R::API . '/billing/packages/search',
            $this->transport->lastRequest()->url,
        );
    }

    #[Test]
    public function thePackageLoaderAsksAnotherServerWhenTheChosenOneIsDisabled(): void
    {
        WhmcsSchema::insertServer(self::API_KEY, 'new.sign.test');
        Capsule::table('tbladdonmodules')->insert([
            'module' => 'signnet_reseller',
            'setting' => Settings::DEFAULT_SERVER,
            'value' => (string) $this->serverId,
        ]);
        Capsule::table('tblservers')->where('id', $this->serverId)->update(['disabled' => 1]);
        $this->queueToken();
        $this->transport->queueData(R::packageList([
            ['id' => 'pkg-1', 'code' => 'STARTER', 'name' => 'Starter', 'isActive' => true]
                + ApiFixtures::packageSummary(),
        ]));

        signnet_PackageLoader(['serverhostname' => '']);

        self::assertStringStartsWith('https://new.sign.test/', $this->transport->lastRequest()->url);
    }

    #[Test]
    public function thePackageLoaderKeepsAnArchivedPackageThatAProductSells(): void
    {
        WhmcsCatalogueSchema::insertProduct('Old portal', 'signnet', ['configoption1' => 'pkg-2']);
        $this->queueToken();
        $this->transport->queueData(R::packageList([
            ['id' => 'pkg-2', 'code' => 'OLD', 'name' => 'Old', 'isActive' => false] + ApiFixtures::packageSummary(),
            ['id' => 'pkg-3', 'code' => 'OLDER', 'name' => 'Older', 'isActive' => false]
                + ApiFixtures::packageSummary(),
            ['id' => 'pkg-1', 'code' => 'STARTER', 'name' => 'Starter', 'isActive' => true]
                + ApiFixtures::packageSummary(),
        ]));

        self::assertSame(
            ['pkg-1' => 'Starter (STARTER)', 'pkg-2' => 'Old (OLD) (archived)'],
            signnet_PackageLoader($this->params()),
        );
    }

    #[Test]
    public function thePackageLoaderAsksForAPackageWhenThereIsNone(): void
    {
        $this->queueToken();
        $this->transport->queueData(R::packageList());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Packages page');

        signnet_PackageLoader($this->params());
    }
}
