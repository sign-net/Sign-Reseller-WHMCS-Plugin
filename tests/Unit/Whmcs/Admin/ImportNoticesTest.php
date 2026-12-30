<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Exception\TransportException;
use SignNet\ResellerApi\Http\Request;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Tests\Support\WhmcsSchema;
use SignNet\Whmcs\Db\ServiceRepository;
use WHMCS\Database\Capsule;

/**
 * What the administrator is told once they click "Import this portal".
 */
final class ImportNoticesTest extends ImportPageTestCase
{
    #[Test]
    public function itImportsThePortalAndSaysHowWhmcsBillsIt(): void
    {
        $this->queueImport();

        $html = $this->post($this->step(self::CLIENT_ID), $this->form());

        $serviceId = (int) (new ServiceRepository())->findByTenant(R::TENANT_ID)?->serviceId;
        self::assertStringContainsString(
            '<div class="alert alert-success">sign.acme.test is imported: service #' . $serviceId . ' for Acme &amp; '
                . 'Co (#7), on order #500.<br>WHMCS bills them 49.00 USD monthly, next due on ' . $this->dueDate . '. '
                . 'It invoices that payment as for any service: the import itself asked for no invoice and no email.'
                . '<br>The portal&#039;s owner signs in as ada@acme.test.<br>'
                . '<a href="clientsservices.php?userid=7&amp;id=' . $serviceId . '">Open service #' . $serviceId,
            $html,
        );
        self::assertStringContainsString('There is no portal to import.', $html);
    }

    #[Test]
    public function aPortalOnAnotherServerIsReadOrderedAndLinkedThere(): void
    {
        $second = WhmcsSchema::insertServer('snk_test_0123456789abcdef0123456789abcdef_0therS3cr3t', 'api2.sign.test');
        $labels = R::labels([R::TENANT_ID => R::HOST]);
        foreach ([self::portal(), self::portal(), $labels, self::portal()] as $answer) {
            $this->transport->queueData($answer);
        }
        $this->queueToken();
        $this->transport->queueData(R::labels());
        $this->transport->queueData($labels);

        $html = $this->post(['server' => (string) $second] + $this->step(self::CLIENT_ID), $this->form());

        self::assertStringContainsString('sign.acme.test is imported: service #', $html);
        self::assertSame($second, (int) Capsule::table('tblhosting')->value('server'));
        self::assertSame(array_fill(0, 3, 'api2.sign.test'), array_map(
            static fn (Request $request): string => (string) parse_url($request->url, PHP_URL_HOST),
            $this->requestsTo('GET ' . R::LABEL),
        ));
    }

    #[Test]
    public function itSaysNothingMoreWhenEverythingMatches(): void
    {
        $portal = self::portal();
        $portal['assignment']['addons'] = [];
        $this->queueImport($portal);

        $html = $this->post($this->step(self::CLIENT_ID), $this->form());

        self::assertStringContainsString('is imported: service #', $html);
        self::assertStringNotContainsString('alert-warning', $html);
    }

    #[Test]
    public function itSaysThatAFreeProductIsNeverInvoiced(): void
    {
        Capsule::table('tblproducts')->update(['paytype' => 'free']);
        $this->queueImport();

        $html = $this->post(
            $this->step(self::CLIENT_ID),
            ['offer' => $this->productId . ':free', 'next_due_date' => ''] + $this->form(),
        );

        self::assertStringContainsString('The product is free, so WHMCS never invoices it.', $html);
    }

    #[Test]
    public function itSaysWhenWhmcsDoesNotSayHowTheServiceReads(): void
    {
        WhmcsFake::$apiHandlers['GetClientsProducts'] = static fn (): array => ['result' => 'error', 'message' => 'No'];
        $this->queueImport();

        self::assertStringContainsString(
            '<div class="alert alert-warning">WHMCS did not say how the service reads now.',
            $this->post($this->step(self::CLIENT_ID), $this->form()),
        );
    }

    #[Test]
    public function itSaysWhenThePortalHoldsAnotherPackage(): void
    {
        Capsule::table('tblproducts')->update(['configoption1' => 'pkg-2']);
        $this->queueImport();

        self::assertStringContainsString(
            'The portal does not hold what the service sells.',
            $this->post($this->step(self::CLIENT_ID), $this->form()),
        );
    }

    #[Test]
    public function itSaysWhenTheClientBecameTheOwner(): void
    {
        $empty = ['owner' => null, 'memberCount' => 0] + self::portal();
        $labels = R::labels([R::TENANT_ID => R::HOST]);
        foreach ([$empty, $empty, $labels, $empty, R::userAdded(), $labels] as $answer) {
            $this->transport->queueData($answer);
        }

        $html = $this->post($this->step(self::CLIENT_ID), ['make_owner' => '1'] + $this->form());

        self::assertStringContainsString('The client is now the portal&#039;s owner.', $html);
    }

    #[Test]
    public function itNamesTheAddonsWhmcsDoesNotBill(): void
    {
        $this->queueImport();

        $html = $this->post($this->step(self::CLIENT_ID), $this->form());

        self::assertStringContainsString(
            '<div class="alert alert-warning">WHMCS bills nothing for these add-ons of the portal, because the product '
                . 'does not sell them or they have no price in USD for this billing cycle: SEATS5 × 2. To bill for '
                . 'them, raise Recurring Amount on the service.<br>',
            $html,
        );
    }

    /**
     * @return iterable<string, array{string, string, string}> The cycle and next due date of the service now, and
     *     what the page makes of them.
     */
    public static function termsWhmcsMayChange(): iterable
    {
        yield 'billed, at another time' => ['Annually', '2030-01-10', 'Active, Annually, next due on 2030-01-10'];
        yield 'never billed' => ['Free Account', '0000-00-00', 'Active, Free Account'];
    }

    #[Test]
    #[DataProvider('termsWhmcsMayChange')]
    public function itSaysWhatWhmcsDidNotKeep(string $cycle, string $nextDueDate, string $nowReads): void
    {
        WhmcsFake::$apiHandlers['GetClientsProducts'] = static fn (): array => [
            'result' => 'success',
            'products' => ['product' => [[
                'status' => 'Active',
                'billingcycle' => $cycle,
                'recurringamount' => '49.00',
                'nextduedate' => $nextDueDate,
            ]]],
        ];
        $this->queueImport();

        $html = $this->post($this->step(self::CLIENT_ID), $this->form());

        self::assertStringContainsString(
            '<div class="alert alert-warning">WHMCS did not keep everything you chose. The service now reads: '
                . $nowReads . '. Correct it on the service.<br>',
            $html,
        );
    }

    #[Test]
    public function itNamesTheOwnerThePortalHasByNow(): void
    {
        $sold = R::label(['owner' => ['email' => 'boss@other.test'] + R::label()['owner']]);
        $this->transport->queueData(self::portal());
        $this->get($this->step(self::CLIENT_ID));
        $labels = R::labels([R::TENANT_ID => R::HOST]);
        foreach ([$sold, $labels, $sold, $labels] as $answer) {
            $this->transport->queueData($answer);
        }

        $html = $this->post($this->step(self::CLIENT_ID), $this->form());

        self::assertStringContainsString('<br>The portal&#039;s owner signs in as boss@other.test.<br>', $html);
    }

    #[Test]
    public function submittingAFinishedImportAgainChangesNothing(): void
    {
        $this->queueImport();
        $this->post($this->step(self::CLIENT_ID), $this->form());
        $this->transport->queueData(self::portal());

        $html = $this->post($this->step(self::CLIENT_ID), $this->form());

        self::assertStringContainsString('manages this portal.', $html);
        self::assertCount(1, $this->whmcs->orders);
    }

    #[Test]
    public function anImportThatStopsLinksToTheServiceItMade(): void
    {
        WhmcsFake::$apiHandlers['AcceptOrder'] = static fn (): array => ['result' => 'error', 'message' => '<i>No</i>'];
        $this->transport->queueData(self::portal());
        $this->transport->queueData(self::portal());
        $this->transport->queueData(R::labels([R::TENANT_ID => R::HOST]));
        $this->transport->queueData(['people' => [], 'total' => 0]);

        $html = $this->post($this->step(self::CLIENT_ID), $this->form());

        $serviceId = (int) Capsule::table('tblhosting')->max('id');
        self::assertStringContainsString(
            '<div class="alert alert-danger">Order #500 and service #' . $serviceId . ' were made, but the import did '
                . 'not finish: &lt;i&gt;No&lt;/i&gt;<br>Open the service. If it shows a &quot;Portal status&quot;, the '
                . 'import did finish. If it does not, cancel the order, then import the portal again.',
            $html,
        );
        self::assertStringContainsString('<br>The portal stays as it is.<br>', $html);
        self::assertStringContainsString(
            'The import of this portal to service #' . $serviceId . ' of Acme &amp; Co (#7) did not finish.',
            $html,
        );
    }

    #[Test]
    public function anImportThatStopsMayHaveMadeTheClientTheOwner(): void
    {
        $empty = ['owner' => null, 'memberCount' => 0] + self::portal();
        foreach ([$empty, $empty, R::labels([R::TENANT_ID => R::HOST]), $empty] as $answer) {
            $this->transport->queueData($answer);
        }
        $this->transport->queue(new TransportException('Operation timed out', true, timedOut: true));
        $this->transport->queueData(R::labels());

        $html = $this->post($this->step(self::CLIENT_ID), ['make_owner' => '1'] + $this->form());

        self::assertStringContainsString('were made, but the import did not finish: ', $html);
        self::assertStringContainsString(
            'Look at the portal&#039;s people in your Sign.net console too: Sign.net may have made the client its '
                . 'owner by now, and cancelling does not undo that.',
            $html,
        );
    }

    /**
     * What Sign.net answers: the page, the import, "Link existing portal", and the list after it.
     *
     * @param array<string, mixed>|null $portal
     */
    private function queueImport(?array $portal = null): void
    {
        $portal ??= self::portal();
        $labels = R::labels([R::TENANT_ID => R::HOST]);
        foreach ([$portal, $portal, $labels, $portal, $labels] as $answer) {
            $this->transport->queueData($answer);
        }
    }
}
