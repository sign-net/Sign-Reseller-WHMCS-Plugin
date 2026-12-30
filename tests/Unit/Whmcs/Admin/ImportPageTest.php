<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Admin;

use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Exception\TransportException;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsCatalogueSchema;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Tests\Support\WhmcsSchema;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use WHMCS\Database\Capsule;
use WHMCS\User\Admin;

/**
 * Importing a portal from the addon's Portals tab: the list, whose portal it is, and the form.
 */
final class ImportPageTest extends ImportPageTestCase
{
    private const LIST_URL = self::MODULE_LINK . '&amp;page=portals&amp;action=import';
    private const OTHER_TENANT = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    #[Test]
    public function itListsThePortalsNoServiceManagesByAddress(): void
    {
        $this->insertService(status: 'Active');
        $this->linkPortal();
        $labels = R::labels([R::TENANT_ID => R::HOST, self::OTHER_TENANT => 'b.test', 'c' => 'a.test']);
        $labels['privateLabels'][1] = [
            'assignedPackage' => ['packageId' => 'pkg-1', 'code' => 'TEAM', 'name' => 'Team <b>'],
            'createdAt' => 1_758_000_000_000,
            'status' => 'Suspended',
        ] + $labels['privateLabels'][1];
        $this->transport->queueData($labels);
        $this->transport->queueData(['people' => [
            ['tenantId' => self::OTHER_TENANT, 'role' => 'owner', 'email' => 'bo@acme.test'] + ApiFixtures::user(),
        ], 'total' => 1]);

        $html = $this->get(self::LIST);

        self::assertStringNotContainsString(R::HOST, $html);
        self::assertStringContainsString(
            '<td>b.test <span class="label label-warning">Suspended</span><br><small>Acme Sign</small></td>'
                . '<td>Bo Chan &lt;bo@acme.test&gt;</td><td>Team &lt;b&gt; (TEAM)</td>'
                . '<td><span class="text-nowrap">2025-09-16</span></td>'
                . '<td><a href="' . self::LIST_URL . '&amp;server='
                . $this->serverId . '&amp;portal=' . self::OTHER_TENANT . '" class="btn btn-default btn-sm">Import</a>',
            $html,
        );
        self::assertLessThan(strpos($html, 'b.test'), strpos($html, 'a.test'));
        self::assertStringContainsString('<p>Portals on this list: 2.</p>', $html);
    }

    #[Test]
    public function itShowsACustomDomainBecauseTheClientMayKnowThePortalByIt(): void
    {
        $labels = R::labels([R::TENANT_ID => R::HOST]);
        $labels['privateLabels'][0]['customDomain'] = 'docs.acme.test';
        $this->transport->queueData($labels);
        $this->transport->queueData(['people' => [], 'total' => 0]);
        $this->transport->queueData(R::label(['customDomain' => 'docs.acme.test']));

        $list = $this->get(self::LIST);
        $portal = $this->get($this->step());

        self::assertStringContainsString('<br><small>Custom domain: docs.acme.test</small></td>', $list);
        self::assertStringContainsString('<th>Custom domain</th>', $portal);
        self::assertStringContainsString('<td>docs.acme.test</td>', $portal);
    }

    #[Test]
    public function itSaysWhichPortalsHaveNoOwnerOrNoPackageOfYours(): void
    {
        $labels = R::labels(['a' => 'a.test', 'b' => 'b.test', 'c' => 'c.test']);
        $labels['privateLabels'][0]['assignedByAnotherReseller'] = false;
        $labels['privateLabels'][1]['assignedByAnotherReseller'] = true;
        $this->transport->queueData($labels);
        $this->transport->queueData(['people' => [], 'total' => 0]);

        $html = $this->get(self::LIST);

        self::assertStringContainsString('a.test<br><small>Acme Sign</small></td><td>None</td><td>None</td>', $html);
        self::assertStringContainsString(
            'b.test<br><small>Acme Sign</small></td><td>None</td><td>A package of another reseller account</td>',
            $html,
        );
        self::assertStringContainsString('c.test<br><small>Acme Sign</small></td><td>None</td><td></td>', $html);
    }

    #[Test]
    public function aPortalWhoseAddressAServiceHasNamesTheService(): void
    {
        $this->insertService(status: 'Active');
        Capsule::table('tblhosting')->update(['domain' => R::HOST, 'packageid' => $this->productId]);
        $this->transport->queueData(R::labels([R::TENANT_ID => R::HOST]));
        $this->transport->queueData(['people' => [], 'total' => 0]);

        $html = $this->get(self::LIST);

        self::assertStringContainsString('Service #101 (Active) of Acme &amp; Co (#7) already has this', $html);
        self::assertStringContainsString(
            '<a href="clientsservices.php?userid=7&amp;id=101">Open service #101</a>',
            $html,
        );
        self::assertStringNotContainsString('>Import</a>', $html);
    }

    #[Test]
    public function itListsEveryServerAndSaysWhichCouldNotBeRead(): void
    {
        WhmcsSchema::insertServer('snk_test_0123456789abcdef0123456789abcdef_0therS3cr3t', 'api2.sign.test');
        Capsule::table('tblservers')->where('hostname', 'api2.sign.test')->update(['name' => 'Second']);
        $this->transport->queue(new TransportException('Operation timed out', true, timedOut: true));
        $this->queueToken();
        $this->transport->queueData(R::labels());

        $html = $this->get(self::LIST);

        self::assertStringContainsString(
            'The portals on the server Sign.net could not be listed: Could not reach Sign.net: Operation timed out',
            $html,
        );
        self::assertStringContainsString('<h3>Second</h3><p>There is no portal to import.</p>', $html);
    }

    #[Test]
    public function aServerWithoutAKeyDoesNotHideTheOthers(): void
    {
        Capsule::table('tblservers')->update(['password' => '']);
        WhmcsSchema::insertServer('snk_test_0123456789abcdef0123456789abcdef_0therS3cr3t', 'api2.sign.test');
        Capsule::table('tblservers')->where('hostname', 'api2.sign.test')->update(['name' => 'Second']);
        $this->transport->queueData(R::labels());

        $html = $this->get(self::LIST);

        self::assertStringContainsString(
            'The portals on the server Sign.net could not be listed: The Sign.net server has no API key',
            $html,
        );
        self::assertStringContainsString('<h3>Second</h3><p>There is no portal to import.</p>', $html);
    }

    #[Test]
    public function theListShowsWhatSignNetAndWhmcsNameAsText(): void
    {
        Capsule::table('tblservers')->update(['name' => 'One <u>']);
        WhmcsSchema::insertServer('snk_test_0123456789abcdef0123456789abcdef_0therS3cr3t', 'api2.sign.test');
        $labels = R::labels(['a' => '<i>a</i>.test']);
        $labels['privateLabels'][0]['appName'] = '<b>Acme</b>';
        $labels['privateLabels'][0]['customDomain'] = '<u>c</u>.test';
        $this->transport->queueData($labels);
        $this->transport->queueData(['people' => [], 'total' => 0]);
        $this->queueToken();
        $this->transport->queueData(R::labels());

        $html = $this->get(self::LIST);

        self::assertStringContainsString('<h3>One &lt;u&gt;</h3>', $html);
        self::assertStringContainsString('&lt;i&gt;a&lt;/i&gt;.test<br><small>&lt;b&gt;Acme&lt;/b&gt;</small>', $html);
        self::assertStringContainsString('Custom domain: &lt;u&gt;c&lt;/u&gt;.test</small>', $html);
    }

    #[Test]
    public function aPortalsPagesNameItsServerWhenThereAreSeveral(): void
    {
        $second = WhmcsSchema::insertServer('snk_test_0123456789abcdef0123456789abcdef_0therS3cr3t', 'api2.sign.test');
        Capsule::table('tblservers')->where('id', $second)->update(['name' => 'Second']);
        $this->transport->queueData(self::portal());

        $html = $this->get(['server' => (string) $second] + $this->step());

        self::assertStringContainsString('<h2>Import sign.acme.test from Second</h2>', $html);
    }

    #[Test]
    public function theHeaderShowsWhatSignNetNamesAsTextAndThatThePortalIsSuspended(): void
    {
        $portal = R::label([
            'primaryHost' => '<i>a</i>.test',
            'customDomain' => '<u>c</u>.test',
            'createdAt' => 1_758_000_000_000,
        ]);
        $portal['assignment']['packageName'] = '<b>Starter</b>';
        $this->transport->queueData($portal);

        $html = $this->get($this->step());

        self::assertStringContainsString('<h2>Import &lt;i&gt;a&lt;/i&gt;.test</h2>', $html);
        self::assertStringContainsString('<td>&lt;u&gt;c&lt;/u&gt;.test</td>', $html);
        self::assertStringContainsString('&lt;b&gt;Starter&lt;/b&gt; (STARTER)', $html);
        self::assertStringContainsString('2025-09-16', $html);
        self::assertStringContainsString('The portal is suspended, and importing it leaves it suspended.', $html);
        self::assertStringContainsString('>Choose another portal</a>', $html);
    }

    #[Test]
    public function theHeaderSaysThatNobodyIsOnThePortal(): void
    {
        $this->transport->queueData(['owner' => null, 'memberCount' => 0] + self::portal());

        self::assertStringContainsString(
            '<td>None. Nobody is on this portal yet.</td><td>0</td>',
            $this->get($this->step()),
        );
    }

    #[Test]
    public function aFormSentWhileSignNetCannotAnswerSaysThatNothingWasOrdered(): void
    {
        $this->transport->queue(new TransportException('Operation timed out', true, timedOut: true));

        $looked = $this->get($this->step(self::CLIENT_ID));
        $sent = $this->post($this->step(self::CLIENT_ID), $this->form());

        self::assertStringContainsString('<div class="alert alert-danger">Could not reach Sign.net: ', $looked);
        self::assertStringContainsString(
            '<div class="alert alert-danger">No order was placed this time. To send the form again, reload this page. '
                . 'Could not reach Sign.net: Operation timed out',
            $sent,
        );
        self::assertStringContainsString('<a href="' . self::LIST_URL . '" class="btn btn-default">Choose', $sent);
        self::assertSame([], $this->whmcs->orders);
    }

    #[Test]
    public function itLooksForTheOwnerButChoosesNobody(): void
    {
        $this->transport->queueData(self::portal());

        $html = $this->get($this->step());

        self::assertStringContainsString('<h2>Import sign.acme.test</h2>', $html);
        self::assertStringContainsString('Ada Lovelace &lt;ada@acme.test&gt;</td><td>3</td>', $html);
        self::assertStringContainsString('Starter (STARTER), SEATS5 × 2', $html);
        self::assertStringContainsString('name="search" value="ada@acme.test"', $html);
        self::assertStringContainsString('<td>Acme &amp; Co (#7)</td><td>ada@acme.test</td><td>Active</td>', $html);
        self::assertStringContainsString('&amp;client=7" class="btn btn-default btn-sm">Choose</a>', $html);
        self::assertStringNotContainsString('name="offer"', $html);
    }

    #[Test]
    public function aClosedClientCannotBeChosen(): void
    {
        Capsule::table('tblclients')->update(['status' => 'Closed']);
        $this->transport->queueData(self::portal());

        $html = $this->get(['search' => 'Ada'] + $this->step());

        self::assertStringContainsString('WHMCS takes no orders for a closed client.', $html);
        self::assertStringNotContainsString('>Choose</a>', $html);
    }

    #[Test]
    public function itSaysWhenNoClientMatches(): void
    {
        $this->transport->queueData(self::portal());

        $html = $this->get(['search' => '<b>Bo</b>'] + $this->step());

        self::assertStringContainsString('No client matches &quot;&lt;b&gt;Bo&lt;/b&gt;&quot;.', $html);
    }

    #[Test]
    public function clientsAreShownAsTextAndThatThereAreMore(): void
    {
        Capsule::table('tblclients')->insert(array_fill(0, 26, [
            'firstname' => 'Zoe',
            'lastname' => 'Tan',
            'companyname' => '',
            'email' => 'z&lt;b&gt;@x.test',
            'status' => '&lt;s&gt;Active',
        ]));
        $this->transport->queueData(self::portal());

        $html = $this->get(['search' => 'Zoe'] + $this->step());

        self::assertStringContainsString('<td>z&lt;b&gt;@x.test</td><td>&lt;s&gt;Active</td>', $html);
        self::assertStringContainsString('There are more clients than these.', $html);
    }

    #[Test]
    public function theFormOffersNoDayBeforeTomorrowAndIsSentOnce(): void
    {
        $this->transport->queueData(self::portal());

        $html = $this->get($this->step(self::CLIENT_ID));

        self::assertStringContainsString('type="date"', $html);
        self::assertStringContainsString('min="' . date('Y-m-d', strtotime('tomorrow')) . '"', $html);
        self::assertStringContainsString('.disabled = true', $html);
    }

    #[Test]
    public function theFormChoosesOnlyTheClientsOwnPaymentMethod(): void
    {
        $this->transport->queueData(self::portal());

        $html = $this->get($this->step(self::CLIENT_ID));

        self::assertStringContainsString('<h3>Import it for Acme &amp; Co (#7), ada@acme.test</h3>', $html);
        self::assertStringContainsString('<option value="" selected>Choose one</option>', $html);
        self::assertStringContainsString('<option value="stripe" selected>Card</option>', $html);
        self::assertStringContainsString('Team portal (#' . $this->productId . '): Monthly, 49.00 USD</option>', $html);
        self::assertSame(2, substr_count($html, ' selected>'));
        self::assertStringNotContainsString('make_owner', $html);
        self::assertStringNotContainsString('Check that this is the right client', $html);
    }

    #[Test]
    public function itWarnsWhenThePortalsOwnerIsNoneOfTheClientsUsers(): void
    {
        $this->transport->queueData(R::label(['status' => 'Active']));

        $html = $this->get($this->step(self::CLIENT_ID));

        self::assertStringContainsString('owner signs in as owner@acme.test, which is neither this client', $html);
    }

    #[Test]
    public function aRefusedFormKeepsWhatWasTyped(): void
    {
        $this->transport->queueData(self::portal());

        $html = $this->post($this->step(self::CLIENT_ID), ['next_due_date' => date('Y-m-d')] + $this->form());

        self::assertStringContainsString('<div class="alert alert-danger">Give a next due date after today.', $html);
        self::assertStringContainsString('value="' . date('Y-m-d') . '"', $html);
        self::assertStringContainsString('<option value="' . $this->productId . ':monthly" selected>', $html);
        self::assertStringContainsString('<option value="banktransfer" selected>', $html);
        self::assertSame([], $this->whmcs->orders);
    }

    #[Test]
    public function itAsksBeforeMakingTheClientTheOwnerOfAPortalNobodyIsOn(): void
    {
        $empty = ['owner' => null, 'memberCount' => 0] + self::portal();
        $this->transport->queueData($empty);
        $this->transport->queueData($empty);

        $html = $this->post($this->step(self::CLIENT_ID), $this->form());

        self::assertStringContainsString('importing it makes the client its owner. Tick the box to agree.', $html);
        self::assertStringContainsString(
            '<input type="checkbox" name="make_owner" value="1"> Make this client the portal&#039;s owner, as '
                . 'ada@acme.test.',
            $html,
        );
        self::assertSame([], $this->whmcs->orders);
    }

    #[Test]
    public function aClientWhoseCurrencyNothingIsPricedInGetsNoForm(): void
    {
        Capsule::table('tblclients')->update(['currency' => WhmcsCatalogueSchema::insertCurrency('EUR')]);
        $this->transport->queueData(self::portal());

        $html = $this->get($this->step(self::CLIENT_ID));

        self::assertStringContainsString(
            'No product that sells a package has a price in EUR, this client&#039;s currency.',
            $html,
        );
        self::assertStringNotContainsString('name="offer"', $html);
    }

    #[Test]
    public function anAdministratorWhoMayNotAddOrdersIsRefused(): void
    {
        foreach ([null, new Admin(['View Orders'])] as $admin) {
            WhmcsFake::$admin = $admin;

            $list = $this->get(self::LIST);
            $sent = $this->post($this->step(self::CLIENT_ID), $this->form());

            self::assertStringContainsString('It needs the permission &quot;Add New Order&quot;.', $list);
            self::assertStringContainsString('It needs the permission &quot;Add New Order&quot;.', $sent);
        }
        self::assertSame([], $this->calls());
        self::assertSame([], $this->whmcs->orders);
    }

    #[Test]
    public function anAddressThatNamesNoPortalShowsTheList(): void
    {
        foreach ([['server' => '99'], ['portal' => 'x']] as $wrong) {
            $this->transport->queueData(R::labels());

            $html = $this->get($wrong + $this->step());

            self::assertStringContainsString('That portal is not on the list. Choose one below.', $html);
            self::assertStringContainsString('<h2>Import existing portals</h2>', $html);
        }
    }
}
