<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsCatalogueSchema;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\Admin\EmailTemplateInstaller;
use SignNet\Whmcs\Db\Rows;
use WHMCS\Database\Capsule;

final class PackagesPageTest extends AdminPageTestCase
{
    #[Test]
    public function itListsThePackagesAndHowMuchOfTheCapTheyUse(): void
    {
        $this->queueToken();
        $this->transport->queueData(R::packageList([
            ApiFixtures::packageSummary(),
            ['id' => 'pkg-2', 'code' => 'OLD', 'isActive' => false] + ApiFixtures::packageSummary(),
        ]));

        $html = $this->get(['page' => 'packages']);

        self::assertStringContainsString('2 of 100 packages used, 1 of them archived.', $html);
        self::assertStringContainsString('<code>STARTER</code>', $html);
        self::assertStringContainsString('19.00 USD', $html);
        self::assertStringContainsString('label-default">Archived', $html);
        self::assertSame([...self::FIRST_CALLS, R::PACKAGES_CALL], $this->calls());
    }

    #[Test]
    public function itSaysWhatTheQuantitiesInAPackageMean(): void
    {
        $this->queueToken();
        $this->transport->queueData(R::quota());

        $html = $this->get(['page' => 'packages', 'action' => 'create']);

        self::assertStringContainsString(
            '<li>Documents and notarisations are given for each cycle of your own Sign.net plan, which is billed '
            . 'monthly, whatever billing cycle the package has.',
            $html,
        );
        self::assertStringContainsString(
            'The portal&#039;s owner takes one seat, and without templates nobody on the portal can make one.',
            $html,
        );
        self::assertStringContainsString(
            'so expect about one notarisation per document. A portal given no notarisations notarises from your own '
            . 'allowance.',
            $html,
        );
        self::assertStringContainsString(
            'The overage bundles are a note for yourself: neither Sign.net nor WHMCS charges your customers for them.',
            $html,
        );
        self::assertStringContainsString(
            'Quantities can be changed later. New quantities only reach portals given the package afterwards',
            $html,
        );
        self::assertSame([...self::FIRST_CALLS, R::QUOTA_CALL], $this->calls());
    }

    #[Test]
    public function itShowsTheFormWhenSignNetDoesNotAnswer(): void
    {
        $this->queueToken();
        $this->transport->queueError(503, 'SERVICE_UNAVAILABLE');

        $html = $this->get(['page' => 'packages', 'action' => 'create']);

        self::assertStringContainsString('<h2>New package</h2>', $html);
        self::assertStringContainsString(
            'are given for each cycle of your own Sign.net plan, whatever billing cycle the package has.',
            $html,
        );
        self::assertStringNotContainsString('alert-danger', $html);
    }

    #[Test]
    public function itWarnsOfAPackageBilledOnAnotherCycleThanThePlan(): void
    {
        $package = R::package('pkg-1', ['documents' => 100]);
        self::assertIsArray($package['billingPackage']);
        $package['billingPackage']['billingCycle'] = 'Annual';
        $this->queueToken();
        $this->transport->queueData($package);
        $this->transport->queueData(R::quota());

        $html = $this->get(['page' => 'packages', 'action' => 'edit', 'id' => 'pkg-1']);

        self::assertStringContainsString(
            '<div class="alert alert-warning">This package is billed annually, but your own Sign.net plan is billed '
            . 'monthly.',
            $html,
        );
    }

    #[Test]
    public function itCreatesAPackageFromTheForm(): void
    {
        $this->queueToken();
        $this->transport->queueData(['id' => 'pkg-9']);
        $this->transport->queueData(R::quota());
        $this->transport->queueData(R::packageList());

        $html = $this->post(['page' => 'packages', 'action' => 'create'], self::newPackage([
            'seats' => ['included' => '10', 'bundle_size' => '5', 'bundle_price' => '9.5'],
            'templates' => ['included' => '0', 'bundle_size' => '', 'bundle_price' => ''],
            'notarizations' => ['included' => '20', 'bundle_size' => '', 'bundle_price' => ''],
        ]));

        self::assertSame([
            'code' => 'pro',
            'name' => 'Pro & Co',
            'description' => null,
            'currency' => 'USD',
            'billingCycle' => 'Annual',
            'basePriceMinor' => 19000,
            'items' => [
                [
                    'itemCode' => 'seats',
                    'includedQty' => 10,
                    'overageBundleSize' => 5,
                    'overageBundlePriceMinor' => 950,
                ],
                [
                    'itemCode' => 'templates',
                    'includedQty' => 0,
                    'overageBundleSize' => 0,
                    'overageBundlePriceMinor' => 0,
                ],
                [
                    'itemCode' => 'notarizations',
                    'includedQty' => 20,
                    'overageBundleSize' => 0,
                    'overageBundlePriceMinor' => 0,
                ],
            ],
        ], $this->bodySentTo(R::CREATE_PACKAGE_CALL));
        self::assertStringContainsString('Package PRO was created in Sign.net.', $html);
        self::assertStringContainsString('This package is billed annually, but your own Sign.net plan', $html);
        self::assertSame(
            [...self::FIRST_CALLS, R::CREATE_PACKAGE_CALL, R::QUOTA_CALL, R::PACKAGES_CALL],
            $this->calls(),
        );
    }

    #[Test]
    public function itSellsNotarisationsInAPackage(): void
    {
        $this->queueToken();
        $this->transport->queueData(['id' => 'pkg-9']);
        $this->transport->queueData(R::packageList());

        $this->post(['page' => 'packages', 'action' => 'create'], self::newPackage([
            'notarizations' => ['included' => '50', 'bundle_size' => '10', 'bundle_price' => '4'],
        ]));

        $notarisations = ['itemCode' => 'notarizations', 'includedQty' => 50, 'overageBundleSize' => 10];
        self::assertSame(
            [$notarisations + ['overageBundlePriceMinor' => 400]],
            $this->bodySentTo(R::CREATE_PACKAGE_CALL)['items'],
        );
    }

    #[Test]
    public function itShowsTheNotarisationsAPackageGives(): void
    {
        $this->queueToken();
        $this->transport->queueData(R::package('pkg-1', ['seats' => 10, 'notarizations' => 50]));

        $html = $this->get(['page' => 'packages', 'action' => 'edit', 'id' => 'pkg-1']);

        self::assertStringContainsString('<td>Notarisations</td>', $html);
        self::assertStringContainsString('name="items[notarizations][included]" value="50"', $html);
    }

    #[Test]
    public function itCountsALineBreakInADescriptionOnceAsTheBrowserAndSignNetDo(): void
    {
        // 1,024 characters to the browser, which submits each of the two line breaks as CR LF.
        $lines = [str_repeat('a', 500), str_repeat('b', 500), str_repeat('c', 22)];
        $this->queueToken();
        $this->transport->queueData(['id' => 'pkg-9']);
        $this->transport->queueData(R::packageList());

        $this->post(
            ['page' => 'packages', 'action' => 'create'],
            ['description' => implode("\r\n", $lines)] + self::newPackage([
                'seats' => ['included' => '10', 'bundle_size' => '', 'bundle_price' => ''],
            ]),
        );

        $description = $this->bodySentTo(R::CREATE_PACKAGE_CALL)['description'];
        self::assertSame(implode("\n", $lines), $description);
        self::assertSame(1024, strlen($description));
    }

    #[Test]
    public function itKeepsTheFormWhenSignNetRefusesThePackage(): void
    {
        $this->queueToken();
        $this->transport->queueError(400, 'code_in_use');

        $html = $this->post(['page' => 'packages', 'action' => 'create'], self::newPackage([
            'seats' => ['included' => '10', 'bundle_size' => '', 'bundle_price' => ''],
        ]));

        self::assertStringContainsString('That code is taken by one of your packages or add-ons', $html);
        self::assertStringContainsString('<h2>New package</h2>', $html);
        self::assertStringContainsString('value="Pro &amp; Co"', $html);
        self::assertSame([...self::FIRST_CALLS, R::CREATE_PACKAGE_CALL], $this->calls());
    }

    #[Test]
    public function itShowsWhichFieldSignNetRefuses(): void
    {
        $this->queueToken();
        $this->transport->queueError(
            400,
            'invalid_request',
            message: 'Invalid request: Value at key "currency": Currency must be a three-letter ISO code, such as SGD.',
        );

        $html = $this->post(
            ['page' => 'packages', 'action' => 'create'],
            ['currency' => 'USDT'] + self::newPackage([]),
        );

        self::assertStringContainsString(
            'Sign.net refused the request as invalid. Sign.net says: &quot;Invalid request: Value at key '
                . '&quot;currency&quot;: Currency must be a three-letter ISO code, such as SGD.&quot;',
            $html,
        );
    }

    #[Test]
    public function itChecksTheNumbersBeforeAskingSignNet(): void
    {
        $html = $this->post(['page' => 'packages', 'action' => 'create'], self::newPackage([
            'seats' => ['included' => 'ten', 'bundle_size' => '', 'bundle_price' => ''],
        ]));

        self::assertStringContainsString('Included seats must be a whole number, 0 or more.', $html);
        self::assertSame([], $this->calls());
    }

    #[Test]
    public function itHoldsTheNameAndDescriptionToWhatSignNetStores(): void
    {
        $html = $this->get(['page' => 'packages', 'action' => 'create']);

        self::assertStringContainsString('maxlength="255" name="name"', $html);
        self::assertStringContainsString('rows="3" maxlength="1024">', $html);
    }

    #[Test]
    public function itRefusesAQuantitySignNetWouldRefuse(): void
    {
        $html = $this->post(['page' => 'packages', 'action' => 'create'], self::newPackage([
            'seats' => ['included' => '10000001', 'bundle_size' => '', 'bundle_price' => ''],
        ]));

        self::assertStringContainsString('Included seats can be at most 10,000,000.', $html);
        self::assertNotContains(R::CREATE_PACKAGE_CALL, $this->calls());
    }

    #[Test]
    public function itShowsWhatSignNetHoldsInTheEditForm(): void
    {
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::package());

        $html = $this->get(['page' => 'packages', 'action' => 'edit', 'id' => 'pkg-1']);

        self::assertStringContainsString('Edit package STARTER', $html);
        self::assertStringContainsString('<input type="hidden" name="code" value="STARTER">', $html);
        self::assertStringContainsString('name="items[seats][bundle_price]" value="9.00"', $html);
        self::assertStringContainsString('For small teams</textarea>', $html);
        self::assertStringContainsString(
            'WHMCS products made from the package start with it, and keep their own price when it changes here.',
            $html,
        );
    }

    #[Test]
    #[DataProvider('holders')]
    public function itSaysHowManyPortalsAnEditDoesNotReach(int $assignedCount, string $holders): void
    {
        $this->queueToken();
        $this->transport->queueData(['assignedCount' => $assignedCount] + ApiFixtures::package());

        $html = $this->get(['page' => 'packages', 'action' => 'edit', 'id' => 'pkg-1']);

        self::assertStringContainsString(
            '<div class="alert alert-info">' . $holders . ' New quantities only reach portals given the package '
            . 'afterwards: a portal that already holds it keeps the ones it was given, from cycle to cycle.</div>',
            $html,
        );
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function holders(): iterable
    {
        yield 'some' => [4, '4 portal(s) hold this package now.'];
        yield 'none' => [0, 'No portal holds this package now.'];
    }

    #[Test]
    public function itKeepsSayingSoWhenAnEditIsRefused(): void
    {
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::package());

        $html = $this->post(['page' => 'packages', 'action' => 'edit', 'id' => 'pkg-1'], [
            'code' => 'STARTER',
            'name' => 'Starter',
            'base_price' => '19.00',
            'items' => ['seats' => ['included' => 'ten']],
        ]);

        self::assertStringContainsString('Included seats must be a whole number, 0 or more.', $html);
        self::assertStringContainsString('<div class="alert alert-info">4 portal(s) hold this package now.', $html);
        self::assertSame([...self::FIRST_CALLS, R::packageCall()], $this->calls());
    }

    #[Test]
    public function itSendsOnlyWhatWasChanged(): void
    {
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::package());
        $this->transport->queueData(['message' => 'Success']);
        $this->transport->queueData(R::packageList([ApiFixtures::packageSummary()]));

        $html = $this->post(['page' => 'packages', 'action' => 'edit', 'id' => 'pkg-1'], [
            'code' => 'STARTER',
            'name' => 'Starter Plus',
            'description' => 'For small teams',
            'base_price' => '19.00',
            'is_active' => '1',
            'items' => ['seats' => ['included' => '10', 'bundle_size' => '5', 'bundle_price' => '9.00']],
        ]);

        self::assertSame(['id' => 'pkg-1', 'name' => 'Starter Plus'], $this->bodySentTo(R::updatePackageCall()));
        self::assertStringContainsString('Package STARTER was saved.', $html);
    }

    #[Test]
    public function itKeepsAnItemTheFormDoesNotShowWhenTheItemsChange(): void
    {
        $this->queueToken();
        $this->transport->queueData(self::packageWithAnUnknownItem());
        $this->transport->queueData(['message' => 'Success']);
        $this->transport->queueData(R::packageList([ApiFixtures::packageSummary()]));

        $this->post(['page' => 'packages', 'action' => 'edit', 'id' => 'pkg-1'], [
            'name' => 'Starter',
            'description' => 'For small teams',
            'base_price' => '19.00',
            'is_active' => '1',
            'items' => ['seats' => ['included' => '12', 'bundle_size' => '5', 'bundle_price' => '9.00']],
        ]);

        $seats = ['itemCode' => 'seats', 'includedQty' => 12, 'overageBundleSize' => 5];
        $storage = ['itemCode' => 'storage', 'includedQty' => 50, 'overageBundleSize' => 0];
        self::assertSame(['id' => 'pkg-1', 'items' => [
            $seats + ['overageBundlePriceMinor' => 900],
            $storage + ['overageBundlePriceMinor' => 0],
        ]], $this->bodySentTo(R::updatePackageCall()));
    }

    #[Test]
    public function anItemTheFormDoesNotShowIsNotAChange(): void
    {
        $this->queueToken();
        $this->transport->queueData(self::packageWithAnUnknownItem());
        $this->transport->queueData(['message' => 'Success']);
        $this->transport->queueData(R::packageList([ApiFixtures::packageSummary()]));

        $this->post(['page' => 'packages', 'action' => 'edit', 'id' => 'pkg-1'], [
            'name' => 'Starter Plus',
            'description' => 'For small teams',
            'base_price' => '19.00',
            'is_active' => '1',
            'items' => ['seats' => ['included' => '10', 'bundle_size' => '5', 'bundle_price' => '9.00']],
        ]);

        self::assertSame(['id' => 'pkg-1', 'name' => 'Starter Plus'], $this->bodySentTo(R::updatePackageCall()));
    }

    #[Test]
    public function aDescriptionsLineBreaksAreNotAChange(): void
    {
        $package = ApiFixtures::package();
        $package['billingPackage'] = ['description' => "For small teams\nof ten"] + ApiFixtures::packageSummary();
        $this->queueToken();
        $this->transport->queueData($package);
        $this->transport->queueData(R::packageList([ApiFixtures::packageSummary()]));

        $html = $this->post(['page' => 'packages', 'action' => 'edit', 'id' => 'pkg-1'], [
            'name' => 'Starter',
            'description' => "For small teams\r\nof ten",
            'base_price' => '19.00',
            'is_active' => '1',
            'items' => ['seats' => ['included' => '10', 'bundle_size' => '5', 'bundle_price' => '9.00']],
        ]);

        self::assertStringContainsString('Nothing was changed.', $html);
        self::assertNotContains(R::updatePackageCall(), $this->calls());
    }

    #[Test]
    public function itArchivesAPackage(): void
    {
        $this->queueToken();
        $this->transport->queueData(['message' => 'Success']);
        $this->transport->queueData(R::packageList());

        $html = $this->post(['page' => 'packages', 'action' => 'archive', 'id' => 'pkg-1'], []);

        self::assertSame(['id' => 'pkg-1', 'isActive' => false], $this->bodySentTo(R::updatePackageCall()));
        self::assertStringContainsString('The package is archived.', $html);
    }

    #[Test]
    public function itNamesTheProductsThatStillSellAnArchivedPackage(): void
    {
        WhmcsCatalogueSchema::insertProduct('Tom &amp; Jerry', 'signnet', ['configoption1' => 'pkg-1']);
        WhmcsCatalogueSchema::insertProduct('Old plan', 'signnet', ['configoption1' => 'pkg-1', 'retired' => 1]);
        WhmcsCatalogueSchema::insertProduct('Web hosting', 'cpanel', ['configoption1' => 'pkg-1']);
        WhmcsCatalogueSchema::insertProduct('Pro portal', 'signnet', ['configoption1' => 'pkg-2']);
        $this->queueToken();
        $this->transport->queueData(['message' => 'Success']);
        $this->transport->queueData(R::packageList([
            ['id' => 'pkg-1', 'code' => 'STARTER', 'isActive' => false] + ApiFixtures::packageSummary(),
            ['id' => 'pkg-2', 'code' => 'PRO', 'isActive' => true] + ApiFixtures::packageSummary(),
        ]));

        $html = $this->post(['page' => 'packages', 'action' => 'archive', 'id' => 'pkg-1'], []);

        self::assertStringContainsString(
            'its code stays taken.</div><div class="alert alert-warning">Tom &amp; Jerry (#1) sells package STARTER, '
            . 'which is archived in Sign.net, so orders for it fail. Retire the product on its Details tab, choose '
            . 'another package on its Module Settings tab, or activate the package. '
            . '<a href="configproducts.php?action=edit&amp;id=1">Open the product</a></div>',
            $html,
        );
        self::assertSame(1, substr_count($html, 'alert-warning'));
    }

    #[Test]
    public function itRefusesAFormWithoutAValidToken(): void
    {
        WhmcsFake::$tokenValid = false;

        $html = $this->post(['page' => 'packages', 'action' => 'archive', 'id' => 'pkg-1'], []);

        self::assertStringContainsString('alert-danger', $html);
        self::assertStringContainsString('Invalid CSRF token.', $html);
        self::assertSame([], $this->calls());
    }

    #[Test]
    public function itOffersToCreateOrLinkAWhmcsProduct(): void
    {
        WhmcsCatalogueSchema::insertGroup('tblproductgroups', 'Portals');
        WhmcsCatalogueSchema::insertProduct('Legacy plan');
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::package());

        $html = $this->get(['page' => 'packages', 'action' => 'product', 'id' => 'pkg-1']);

        self::assertStringContainsString('Sell Starter (STARTER) in WHMCS', $html);
        self::assertStringContainsString('offer only products with larger packages', $html);
        self::assertStringContainsString('priced at 19.00 USD, monthly', $html);
        self::assertStringContainsString('<option value="1">Portals</option>', $html);
        self::assertStringContainsString('Legacy plan (#1)', $html);
    }

    #[Test]
    public function itShowsWhmcsNamesAsTheAdministratorTypedThem(): void
    {
        // WHMCS keeps what administrators type HTML-encoded.
        WhmcsCatalogueSchema::insertGroup('tblproductgroups', 'Web &amp; Mail');
        WhmcsCatalogueSchema::insertGroup('tblservergroups', 'EU &amp; UK');
        WhmcsCatalogueSchema::insertProduct('Tom &amp; Jerry');
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::package());

        $html = $this->get(['page' => 'packages', 'action' => 'product', 'id' => 'pkg-1']);

        self::assertStringContainsString('>Web &amp; Mail</option>', $html);
        self::assertStringContainsString('>EU &amp; UK</option>', $html);
        self::assertStringContainsString('>Tom &amp; Jerry (#1)</option>', $html);
        self::assertStringNotContainsString('&amp;amp;', $html);
    }

    #[Test]
    public function itCreatesAWhmcsProductForAPackage(): void
    {
        $groupId = WhmcsCatalogueSchema::insertGroup('tblproductgroups', 'Portals');
        WhmcsFake::$apiHandlers['AddProduct'] = static fn (): array => ['result' => 'success', 'pid' => 42];
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::package());

        $html = $this->post(['page' => 'packages', 'action' => 'product', 'id' => 'pkg-1'], [
            'group_id' => (string) $groupId,
            'name' => '',
            'server_group_id' => '',
            'over_allowance' => 'auto',
            'termination' => 'never',
            'usage' => 'charged',
            'people' => 'within_seats',
            'branding' => 'shown',
        ]);

        $expected = [
            'gid' => $groupId,
            'name' => 'Starter',
            'welcomeemail' => EmailTemplateInstaller::findId(),
            'configoption1' => 'pkg-1',
            'configoption2' => 'auto',
            'configoption3' => 'never',
            'configoption4' => 'charged',
            'configoption5' => 'within_seats',
            'configoption6' => 'shown',
        ];
        self::assertSame($expected, array_intersect_key(WhmcsFake::$apiCalls[0]['values'], $expected));
        self::assertStringContainsString('<a href="configproducts.php?action=edit&amp;id=42">', $html);
        self::assertStringNotContainsString('has no price in', $html);
        self::assertSame(2, Capsule::table('tblcustomfields')->where('relid', 42)->count());
    }

    #[Test]
    public function itNamesTheCurrenciesANewProductHasNoPriceIn(): void
    {
        WhmcsCatalogueSchema::insertCurrency('EUR');
        WhmcsCatalogueSchema::insertCurrency('GBP');
        $groupId = WhmcsCatalogueSchema::insertGroup('tblproductgroups', 'Portals');
        WhmcsFake::$apiHandlers['AddProduct'] = static fn (): array => ['result' => 'success', 'pid' => 42];
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::package());

        $html = $this->post(['page' => 'packages', 'action' => 'product', 'id' => 'pkg-1'], [
            'group_id' => (string) $groupId,
        ]);

        self::assertStringContainsString(
            '<div class="alert alert-warning">The product has no price in EUR, GBP. Enter it on the Pricing tab: '
            . 'Sign.net prices the package in USD only.</div>',
            $html,
        );
        $pricing = WhmcsFake::$apiCalls[0]['values']['pricing'];
        self::assertSame([1], array_keys($pricing), 'No exchange rate is guessed.');
    }

    #[Test]
    public function itDoesNotSellAnArchivedPackage(): void
    {
        $groupId = WhmcsCatalogueSchema::insertGroup('tblproductgroups', 'Portals');
        $this->queueToken();
        $package = ApiFixtures::package();
        $package['billingPackage'] = ['isActive' => false] + ApiFixtures::packageSummary();
        $this->transport->queueData($package);

        $html = $this->post(['page' => 'packages', 'action' => 'product', 'id' => 'pkg-1'], [
            'group_id' => (string) $groupId,
            'name' => '',
            'server_group_id' => '',
            'over_allowance' => 'hold',
            'termination' => 'never',
        ]);

        self::assertStringContainsString(
            'Package STARTER is archived in Sign.net, so orders for a product selling it would fail. Activate it '
            . 'to sell it in WHMCS.',
            $html,
        );
        self::assertStringNotContainsString('Create product', $html);
        self::assertSame([], WhmcsFake::$apiCalls);
    }

    #[Test]
    public function itLinksAnExistingProductToAPackage(): void
    {
        $productId = WhmcsCatalogueSchema::insertProduct('Legacy plan');
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::package());

        $html = $this->post(
            ['page' => 'packages', 'action' => 'link', 'id' => 'pkg-1'],
            ['product_id' => (string) $productId],
        );

        $product = Rows::first(Capsule::table('tblproducts')->where('id', $productId));
        self::assertNotNull($product);
        self::assertSame(['signnet', 'pkg-1'], [$product['servertype'], $product['configoption1']]);
        self::assertStringContainsString('now sells package STARTER through Sign.net.', $html);
    }

    #[Test]
    public function itLinksNoProductOfAnotherModule(): void
    {
        WhmcsCatalogueSchema::insertProduct('Legacy plan');
        WhmcsCatalogueSchema::insertProduct('Imported plan', '', ['servertype' => null]);
        WhmcsCatalogueSchema::insertProduct('Starter portal', 'signnet');
        $hostingId = WhmcsCatalogueSchema::insertProduct('Web hosting', 'cpanel');
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::package());

        $html = $this->post(
            ['page' => 'packages', 'action' => 'link', 'id' => 'pkg-1'],
            ['product_id' => (string) $hostingId],
        );

        self::assertStringContainsString(
            '<div class="alert alert-danger">WHMCS product #4 uses the cpanel module, and linking it would replace '
            . 'that module and its settings.',
            $html,
        );
        self::assertStringContainsString('>Legacy plan (#1)</option>', $html);
        self::assertStringContainsString('>Imported plan (#2)</option>', $html);
        self::assertStringContainsString('>Starter portal (#3)</option>', $html);
        self::assertStringNotContainsString('>Web hosting', $html);
    }

    /**
     * The fixture package, also selling an item this plugin has no field for.
     *
     * @return array<string, mixed>
     */
    private static function packageWithAnUnknownItem(): array
    {
        $package = ApiFixtures::package();
        self::assertIsArray($package['items']);
        $package['items'][] = [
            'id' => 'pi-2',
            'packageId' => 'pkg-1',
            'itemCode' => 'storage',
            'includedQty' => 50,
            'overageBundleSize' => 0,
            'overageBundlePriceMinor' => 0,
        ];

        return $package;
    }

    /**
     * @param array<string, array<string, string>> $items
     *
     * @return array<string, mixed>
     */
    private static function newPackage(array $items): array
    {
        return [
            'code' => 'pro',
            'name' => 'Pro &amp; Co',
            'description' => '',
            'currency' => 'USD',
            'billing_cycle' => 'Annual',
            'base_price' => '190',
            'items' => $items + ['documents' => ['included' => '', 'bundle_size' => '', 'bundle_price' => '']],
        ];
    }
}
