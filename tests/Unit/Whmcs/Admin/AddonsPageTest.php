<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Model\Addon;
use SignNet\Tests\Support\SignNetResponses;
use SignNet\Tests\Support\WhmcsCatalogueSchema;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\Catalogue\ConfigOptionFactory;
use WHMCS\Database\Capsule;

final class AddonsPageTest extends AdminPageTestCase
{
    #[Test]
    public function itListsTheAddonsAndHowMuchOfTheCapTheyUse(): void
    {
        $this->queueToken();
        $this->transport->queueData(SignNetResponses::addonList());

        $html = $this->get(['page' => 'addons']);

        self::assertStringContainsString('1 of 100 add-ons used, 0 of them archived.', $html);
        self::assertStringContainsString('<code>SEATS5</code>', $html);
        self::assertStringContainsString('5.00 USD', $html);
        self::assertSame([...self::FIRST_CALLS, SignNetResponses::ADDONS_CALL], $this->calls());
    }

    #[Test]
    public function itSaysWhenWhatAnAddonGrantsRenews(): void
    {
        $this->queueToken();
        $this->transport->queueData(SignNetResponses::quota());

        $html = $this->get(['page' => 'addons', 'action' => 'create']);

        self::assertStringContainsString(
            '<li>Documents and notarisations are given for each cycle of your own Sign.net plan, which is billed '
            . 'monthly, whatever billing cycle the add-on has.',
            $html,
        );
        self::assertStringContainsString('How many of each item one unit grants.', $html);
        self::assertStringContainsString('WHMCS can sell a one-time add-on only on one-time products', $html);
    }

    #[Test]
    public function itWarnsOfAnAddonBilledOnAnotherCycleThanThePlan(): void
    {
        $annual = ['subscription' => ['packageName' => 'Reseller Pro', 'billingCycle' => 'Annual']];
        $this->queueToken();
        $this->transport->queueData(SignNetResponses::addon('add-1', 'DOCS100', ['documents' => 100]));
        $this->transport->queueData($annual + SignNetResponses::quota());

        $html = $this->get(['page' => 'addons', 'action' => 'edit', 'id' => 'add-1']);

        self::assertStringContainsString(
            '<div class="alert alert-warning">This add-on is billed monthly, but your own Sign.net plan is billed '
            . 'annually.',
            $html,
        );
    }

    #[Test]
    public function itCreatesAnAddonFromTheForm(): void
    {
        $annual = ['subscription' => ['packageName' => 'Reseller Pro', 'billingCycle' => 'Annual']];
        $this->queueToken();
        $this->transport->queueData(['id' => 'add-9']);
        $this->transport->queueData($annual + SignNetResponses::quota());
        $this->transport->queueData(ApiFixtures::page('addons', []));

        $html = $this->post(['page' => 'addons', 'action' => 'create'], [
            'code' => 'DOCS100',
            'name' => '100 documents',
            'description' => 'More documents',
            'currency' => 'USD',
            'billing_cycle' => 'Monthly',
            'price' => '15',
            'items' => ['documents' => ['granted' => '100'], 'seats' => ['granted' => '']],
        ]);

        self::assertSame([
            'code' => 'DOCS100',
            'name' => '100 documents',
            'description' => 'More documents',
            'currency' => 'USD',
            'priceMinor' => 1500,
            'billingCycle' => 'Monthly',
            'items' => [['itemCode' => 'documents', 'grantedQty' => 100]],
        ], $this->bodySentTo(SignNetResponses::CREATE_ADDON_CALL));
        self::assertStringContainsString('Add-on DOCS100 was created in Sign.net.', $html);
        self::assertStringContainsString('This add-on is billed monthly, but your own Sign.net plan', $html);
    }

    #[Test]
    public function itHoldsTheNameAndDescriptionToWhatSignNetStores(): void
    {
        $html = $this->get(['page' => 'addons', 'action' => 'create']);

        self::assertStringContainsString('maxlength="255" name="name"', $html);
        self::assertStringContainsString('rows="3" maxlength="1024">', $html);
    }

    #[Test]
    public function itRefusesAGrantSignNetWouldRefuse(): void
    {
        $html = $this->post(['page' => 'addons', 'action' => 'create'], [
            'code' => 'DOCS100',
            'name' => '100 documents',
            'description' => '',
            'currency' => 'USD',
            'billing_cycle' => 'Monthly',
            'price' => '15',
            'items' => ['documents' => ['granted' => '10000001']],
        ]);

        self::assertStringContainsString('Documents granted per unit can be at most 10,000,000.', $html);
        self::assertSame([], $this->calls());
    }

    #[Test]
    public function itCreatesAnAddonThatGrantsNotarisations(): void
    {
        $this->queueToken();
        $this->transport->queueData(['id' => 'add-9']);
        $this->transport->queueData(ApiFixtures::page('addons', []));

        $this->post(['page' => 'addons', 'action' => 'create'], [
            'code' => 'NOTARY25',
            'name' => '25 notarisations',
            'description' => '',
            'currency' => 'USD',
            'billing_cycle' => 'Monthly',
            'price' => '10',
            'items' => ['notarizations' => ['granted' => '25']],
        ]);

        self::assertSame(
            [['itemCode' => 'notarizations', 'grantedQty' => 25]],
            $this->bodySentTo(SignNetResponses::CREATE_ADDON_CALL)['items'],
        );
    }

    #[Test]
    public function itExplainsWhyTheGrantsOfAnAttachedAddonCannotChange(): void
    {
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::addon());

        $html = $this->get(['page' => 'addons', 'action' => 'edit', 'id' => 'add-1']);

        self::assertStringContainsString('disabled name="items[seats][granted]" value="5"', $html);
        self::assertStringContainsString('what one unit grants can no longer change', $html);
        self::assertStringContainsString('name="price" value="5.00"', $html);
    }

    #[Test]
    public function itChangesOnlyThePriceOfAnAddonWhoseGrantsAreLocked(): void
    {
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::addon());
        $this->transport->queueData(['message' => 'Success']);
        $this->transport->queueData(SignNetResponses::addonList());

        $this->post(['page' => 'addons', 'action' => 'edit', 'id' => 'add-1'], [
            'code' => 'SEATS5',
            'name' => '5 seats',
            'description' => 'Five more seats',
            'price' => '6.00',
            'is_active' => '1',
        ]);

        self::assertSame(
            ['id' => 'add-1', 'priceMinor' => 600],
            $this->bodySentTo(SignNetResponses::updateAddonCall()),
        );
    }

    #[Test]
    public function itKeepsShowingTheLockedGrantsWhenASaveFails(): void
    {
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::addon());

        $html = $this->post(['page' => 'addons', 'action' => 'edit', 'id' => 'add-1'], [
            'code' => 'SEATS5',
            'currency' => 'USD',
            'billing_cycle' => 'Monthly',
            'name' => '5 seats',
            'description' => 'Five more seats',
            'price' => 'six',
            'is_active' => '1',
        ]);

        self::assertStringContainsString('Price must be an amount', $html);
        self::assertStringContainsString('disabled name="items[seats][granted]" value="5"', $html);
        self::assertStringContainsString('name="price" value="six"', $html);
        self::assertSame([...self::FIRST_CALLS, SignNetResponses::addonCall()], $this->calls());
    }

    #[Test]
    public function itChangesTheGrantsOfAnAddonNeverAttached(): void
    {
        $this->queueToken();
        $this->transport->queueData(['areGrantsLocked' => false, 'activeAttachments' => 0] + ApiFixtures::addon());
        $this->transport->queueData(['message' => 'Success']);
        $this->transport->queueData(SignNetResponses::addonList());

        $this->post(['page' => 'addons', 'action' => 'edit', 'id' => 'add-1'], [
            'name' => '10 seats',
            'description' => 'Five more seats',
            'price' => '5.00',
            'is_active' => '1',
            'items' => ['seats' => ['granted' => '10']],
        ]);

        self::assertSame(
            ['id' => 'add-1', 'name' => '10 seats', 'items' => [['itemCode' => 'seats', 'grantedQty' => 10]]],
            $this->bodySentTo(SignNetResponses::updateAddonCall()),
        );
    }

    #[Test]
    public function itKeepsAGrantTheFormDoesNotShowWhenTheGrantsChange(): void
    {
        $this->queueToken();
        $this->transport->queueData([
            'items' => [
                ['id' => 'ai-1', 'addonId' => 'add-1', 'itemCode' => 'seats', 'grantedQty' => 5],
                ['id' => 'ai-2', 'addonId' => 'add-1', 'itemCode' => 'storage', 'grantedQty' => 20],
            ],
            'areGrantsLocked' => false,
            'activeAttachments' => 0,
        ] + ApiFixtures::addon());
        $this->transport->queueData(['message' => 'Success']);
        $this->transport->queueData(SignNetResponses::addonList());

        $this->post(['page' => 'addons', 'action' => 'edit', 'id' => 'add-1'], [
            'name' => '5 seats',
            'description' => 'Five more seats',
            'price' => '5.00',
            'is_active' => '1',
            'items' => ['seats' => ['granted' => '6']],
        ]);

        self::assertSame(['id' => 'add-1', 'items' => [
            ['itemCode' => 'seats', 'grantedQty' => 6],
            ['itemCode' => 'storage', 'grantedQty' => 20],
        ]], $this->bodySentTo(SignNetResponses::updateAddonCall()));
    }

    #[Test]
    public function itOffersTheConfigurableOptionOnSignNetProducts(): void
    {
        WhmcsCatalogueSchema::insertProduct('Starter portal', 'signnet');
        WhmcsCatalogueSchema::insertProduct('Web hosting', 'cpanel');
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::addon());

        $html = $this->get(['page' => 'addons', 'action' => 'option', 'id' => 'add-1']);

        self::assertStringContainsString(
            'a Quantity option named &quot;addon_SEATS5|5 seats&quot;, priced at 5.00 USD per unit, monthly, and the '
            . 'same per month on products billed on other cycles.',
            $html,
        );
        self::assertStringContainsString(
            'type="number" class="form-control" min="1" name="max_quantity" value="100"',
            $html,
        );
        self::assertStringContainsString(
            'The most units one order can take: 1 or more, because WHMCS reads a maximum of 0 as no limit. '
            . 'Customers can always choose 0. To stop selling the add-on, untick every product under '
            . '&quot;Offer it on&quot; or, if customers already have it, hide the option in its option group.',
            $html,
        );
        self::assertStringContainsString('Starter portal (#1)', $html);
        self::assertStringNotContainsString('Web hosting', $html);
    }

    #[Test]
    public function itOffersAOneTimeAddonOnOneTimeProductsOnly(): void
    {
        WhmcsCatalogueSchema::insertProduct('Starter portal', 'signnet');
        WhmcsCatalogueSchema::insertProduct('Lifetime portal', 'signnet', ['paytype' => 'onetime']);
        $this->queueToken();
        $this->transport->queueData(self::addonWith(['billingCycle' => 'OneTime']));

        $html = $this->get(['page' => 'addons', 'action' => 'option', 'id' => 'add-1']);

        self::assertStringContainsString('priced at 5.00 USD per unit, one time.', $html);
        self::assertStringContainsString('Lifetime portal (#2)', $html);
        self::assertStringNotContainsString('Starter portal', $html);
        self::assertStringContainsString(
            'On a recurring product, WHMCS would charge this add-on&#039;s price every month, or not at all. To sell '
            . 'it there, create an add-on with a recurring billing cycle instead.',
            $html,
        );
    }

    #[Test]
    public function itSaysWhenNoProductSuitsTheAddon(): void
    {
        WhmcsCatalogueSchema::insertProduct('Starter portal', 'signnet');
        $this->queueToken();
        $this->transport->queueData(self::addonWith(['billingCycle' => 'OneTime']));

        $html = $this->get(['page' => 'addons', 'action' => 'option', 'id' => 'add-1']);

        self::assertStringContainsString('No one-time WHMCS product uses the Sign.net module yet.', $html);
    }

    #[Test]
    public function itAsksToUntickAProductBilledAnotherWayThatOffersTheAddonAlready(): void
    {
        $productId = WhmcsCatalogueSchema::insertProduct('Starter portal', 'signnet');
        (new ConfigOptionFactory())->save(Addon::fromArray(ApiFixtures::addon()), 10, [$productId]);
        Capsule::table('tblproducts')->where('id', $productId)->update(['paytype' => 'onetime']);
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::addon());

        $html = $this->get(['page' => 'addons', 'action' => 'option', 'id' => 'add-1']);

        self::assertStringContainsString(
            'value="1" checked> Starter portal (#1): WHMCS charges it wrongly here, so untick it</label>',
            $html,
        );
        self::assertStringContainsString(
            'Recurring products using the Sign.net module. On a one-time product, WHMCS would charge this add-on '
            . 'for one month only, and on a free one not at all.',
            $html,
        );
    }

    #[Test]
    public function itMakesNoOptionForAnArchivedAddon(): void
    {
        $productId = WhmcsCatalogueSchema::insertProduct('Starter portal', 'signnet');
        $this->queueToken();
        $this->transport->queueData(self::addonWith(['isActive' => false]));

        $html = $this->post(['page' => 'addons', 'action' => 'option', 'id' => 'add-1'], [
            'max_quantity' => '10',
            'products' => [(string) $productId],
        ]);

        self::assertStringContainsString(
            '<div class="alert alert-warning">Add-on SEATS5 is archived in Sign.net, so orders for it would fail. '
            . 'Activate it to sell it in WHMCS.</div>',
            $html,
        );
        self::assertStringNotContainsString('Create configurable option', $html);
        self::assertNull((new ConfigOptionFactory())->find('SEATS5'));
    }

    #[Test]
    public function itStopsSellingAnArchivedAddonThatHasAnOption(): void
    {
        $productId = WhmcsCatalogueSchema::insertProduct('Starter portal', 'signnet');
        (new ConfigOptionFactory())->save(Addon::fromArray(ApiFixtures::addon()), 10, [$productId]);
        $this->queueToken();
        $this->transport->queueData(self::addonWith(['isActive' => false]));

        $html = $this->post(['page' => 'addons', 'action' => 'option', 'id' => 'add-1'], ['max_quantity' => '10']);

        self::assertStringContainsString('offered on 0 product(s).', $html);
        self::assertStringContainsString(
            'This add-on is archived in Sign.net, so orders for it fail. Activate it, untick every product or, if '
            . 'customers already have it, hide the option in its option group.',
            $html,
        );
        self::assertSame([], (new ConfigOptionFactory())->find('SEATS5')?->linkedProductIds);
    }

    #[Test]
    public function itNamesTheCurrenciesAnOptionHasNoPriceIn(): void
    {
        WhmcsCatalogueSchema::insertCurrency('EUR');
        WhmcsCatalogueSchema::insertCurrency('GBP');
        $productId = WhmcsCatalogueSchema::insertProduct('Starter portal', 'signnet');
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::addon());

        $form = $this->post(['page' => 'addons', 'action' => 'option', 'id' => 'add-1'], [
            'max_quantity' => '10',
            'products' => [(string) $productId],
        ]);
        $this->transport->queueData(SignNetResponses::addonList());
        $list = $this->get(['page' => 'addons']);

        self::assertStringContainsString(
            '<div class="alert alert-warning">The option has no price in EUR, GBP. Enter it in the option group: '
            . 'Sign.net prices the add-on in USD only. '
            . '<a href="configproductoptions.php?action=managegroup&amp;id=1">Open the option group</a></div>',
            $form,
        );
        self::assertStringContainsString(
            'WHMCS has no price for add-on SEATS5 in EUR, GBP. Enter it in the option group.',
            $list,
        );
        self::assertSame(1, Capsule::table('tblpricing')->count(), 'No exchange rate is guessed.');
    }

    #[Test]
    public function itAsksForNoPriceForAFreeAddon(): void
    {
        WhmcsCatalogueSchema::insertCurrency('EUR');
        $productId = WhmcsCatalogueSchema::insertProduct('Starter portal', 'signnet');
        $free = ['priceMinor' => 0] + ApiFixtures::addonSummary();
        $this->queueToken();
        $this->transport->queueData(['addon' => ['description' => null] + $free] + ApiFixtures::addon());

        $form = $this->post(['page' => 'addons', 'action' => 'option', 'id' => 'add-1'], [
            'max_quantity' => '10',
            'products' => [(string) $productId],
        ]);
        $this->transport->queueData(ApiFixtures::page('addons', [$free]));
        $list = $this->get(['page' => 'addons']);

        self::assertStringContainsString('This add-on is sold through option group', $form);
        self::assertStringNotContainsString('has no price', $form);
        self::assertStringContainsString('SEATS5', $list);
        self::assertStringNotContainsString('has no price', $list);
    }

    #[Test]
    public function itRefusesAMaximumQuantityOf0WhichWhmcsReadsAsNoLimit(): void
    {
        $productId = WhmcsCatalogueSchema::insertProduct('Starter portal', 'signnet');
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::addon());
        $this->post(['page' => 'addons', 'action' => 'option', 'id' => 'add-1'], [
            'max_quantity' => '10',
            'products' => [(string) $productId],
        ]);
        $this->transport->queueData(ApiFixtures::addon());

        $html = $this->post(['page' => 'addons', 'action' => 'option', 'id' => 'add-1'], [
            'max_quantity' => '0',
            'products' => [],
        ]);

        self::assertStringContainsString(
            '<div class="alert alert-danger">Maximum quantity must be a whole number, 1 or more.</div>',
            $html,
        );
        self::assertStringContainsString('value="1"> Starter portal (#1)', $html, 'Unticked, as it was posted.');
        $option = (new ConfigOptionFactory())->find('SEATS5');
        self::assertSame([10, [$productId]], [$option?->maxQuantity, $option?->linkedProductIds]);
    }

    #[Test]
    public function itNamesTheOptionGroupAsTheAddonIsNamedOnceSaved(): void
    {
        $productId = WhmcsCatalogueSchema::insertProduct('Starter portal', 'signnet');
        $this->queueToken();
        $this->transport->queueData(self::addonWith(['name' => '<b>Seats</b> & more']));

        $html = $this->post(['page' => 'addons', 'action' => 'option', 'id' => 'add-1'], [
            'max_quantity' => '25',
            'products' => [(string) $productId],
        ]);

        self::assertStringContainsString(
            'saved in group &quot;Sign.net add-on: &lt;b&gt;Seats&lt;/b&gt; &amp; more&quot; and offered on 1',
            $html,
        );
    }

    #[Test]
    public function itExplainsWhyAnAddonsCodeCannotBecomeAnOption(): void
    {
        $productId = WhmcsCatalogueSchema::insertProduct('Starter portal', 'signnet');
        $this->queueToken();
        $this->transport->queueData(self::addonWith(['code' => 'QA1.SEATS']));

        $html = $this->post(['page' => 'addons', 'action' => 'option', 'id' => 'add-1'], [
            'max_quantity' => '25',
            'products' => [(string) $productId],
        ]);

        self::assertStringContainsString(
            '<div class="alert alert-danger">Add-on QA1.SEATS cannot be sold as a configurable option: the module '
            . 'only reads codes made of the letters A to Z, digits, hyphens and underscores. Create an add-on with '
            . 'such a code to sell it in WHMCS.</div>',
            $html,
        );
        self::assertNull((new ConfigOptionFactory())->find('QA1.SEATS'));
    }

    #[Test]
    public function itCreatesTheConfigurableOptionForAnAddon(): void
    {
        $productId = WhmcsCatalogueSchema::insertProduct('Starter portal', 'signnet');
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::addon());

        $html = $this->post(['page' => 'addons', 'action' => 'option', 'id' => 'add-1'], [
            'max_quantity' => '25',
            'products' => [(string) $productId],
        ]);

        $option = (new ConfigOptionFactory())->find('SEATS5');
        self::assertNotNull($option);
        self::assertSame([25, [$productId]], [$option->maxQuantity, $option->linkedProductIds]);
        self::assertStringContainsString(
            'offered on 1 product(s). <a href="configproductoptions.php?action=managegroup&amp;id=' . $option->groupId,
            $html,
        );
    }

    #[Test]
    public function itNamesTheProductsThatStillOfferAnAddonItArchives(): void
    {
        $starterId = WhmcsCatalogueSchema::insertProduct('Starter portal', 'signnet');
        $proId = WhmcsCatalogueSchema::insertProduct('Pro & more', 'signnet');
        WhmcsCatalogueSchema::insertProduct('Basic portal', 'signnet');
        (new ConfigOptionFactory())->save(Addon::fromArray(ApiFixtures::addon()), 0, [$starterId, $proId]);
        $this->queueToken();
        $this->transport->queueData(['message' => 'Success']);
        $this->transport->queueData(SignNetResponses::addonList(active: false));

        $html = $this->post(['page' => 'addons', 'action' => 'archive', 'id' => 'add-1'], []);

        self::assertStringContainsString(
            'its code stays taken.</div><div class="alert alert-warning">Add-on SEATS5 is archived in Sign.net, but '
            . 'WHMCS still offers it on Pro &amp; more (#2), Starter portal (#1), and orders for it fail. Activate '
            . 'it, untick every product or, if customers already have it, hide the option in its option group. '
            . '<a href="addonmodules.php?module=signnet_reseller&amp;page=addons&amp;action=option&amp;id=add-1">'
            . 'Open its configurable option</a></div>',
            $html,
        );
        self::assertSame(1, substr_count($html, 'alert-warning'), 'Its other problems end when it is unticked.');
    }

    #[Test]
    public function itPointsOutAnOptionWithNoLimitAndAProductItIsChargedWronglyOn(): void
    {
        $starterId = WhmcsCatalogueSchema::insertProduct('Starter portal', 'signnet');
        $lifetimeId = WhmcsCatalogueSchema::insertProduct('Lifetime portal', 'signnet');
        $trialId = WhmcsCatalogueSchema::insertProduct('Trial portal', 'signnet');
        (new ConfigOptionFactory())
            ->save(Addon::fromArray(ApiFixtures::addon()), 0, [$starterId, $lifetimeId, $trialId]);
        Capsule::table('tblproducts')->where('id', $lifetimeId)->update(['paytype' => 'onetime']);
        Capsule::table('tblproducts')->where('id', $trialId)->update(['paytype' => 'free']);
        $this->queueToken();
        $this->transport->queueData(SignNetResponses::addonList());

        $html = $this->get(['page' => 'addons']);

        self::assertStringContainsString(
            'WHMCS charges add-on SEATS5 wrongly on Lifetime portal (#2), Trial portal (#3): an add-on and its '
            . 'product must both be recurring, or both one-time. Untick it there.',
            $html,
        );
        self::assertStringContainsString(
            'One order can take any number of add-on SEATS5: its maximum is 0, which WHMCS reads as no limit. Enter '
            . 'a maximum and save.',
            $html,
        );
    }

    #[Test]
    #[DataProvider('optionsWithoutAProblem')]
    public function itPointsOutNothingAboutAnOptionThatIsRightOrNotOffered(
        bool $isActive,
        int $maxQuantity,
        bool $isHidden,
        bool $isOffered,
    ): void {
        $productId = WhmcsCatalogueSchema::insertProduct('Starter portal', 'signnet');
        (new ConfigOptionFactory())
            ->save(Addon::fromArray(ApiFixtures::addon()), $maxQuantity, $isOffered ? [$productId] : []);
        Capsule::table('tblproductconfigoptions')->update(['hidden' => $isHidden ? 1 : 0]);
        $this->queueToken();
        $this->transport->queueData(SignNetResponses::addonList(active: $isActive));

        self::assertStringNotContainsString('alert-warning', $this->get(['page' => 'addons']));
    }

    /**
     * @return iterable<string, array{bool, int, bool, bool}>
     */
    public static function optionsWithoutAProblem(): iterable
    {
        yield 'active, with a maximum' => [true, 10, false, true];
        yield 'archived, but hidden in WHMCS' => [false, 10, true, true];
        yield 'archived and unlimited, but offered on no product' => [false, 0, false, false];
    }

    /**
     * @param array<string, mixed> $summary Overrides of the add-on's catalogue row.
     *
     * @return array<string, mixed>
     */
    private static function addonWith(array $summary): array
    {
        $data = ApiFixtures::addon();

        return ['addon' => $summary + (array) $data['addon']] + $data;
    }
}
