<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Import;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Exception\TransportException;
use SignNet\Tests\Support\MysqlLocks;
use SignNet\Tests\Support\PortalImportTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsCatalogueSchema;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Whmcs\Admin\Dashboard\AttentionList;
use SignNet\Whmcs\Db\Rows;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Import\PortalImport;
use SignNet\Whmcs\Provisioning\InvalidOrderException;
use WHMCS\Database\Capsule;

/**
 * Imports that are refused or stop part way: what they leave behind, and how they are done again.
 */
final class StoppedImportTest extends PortalImportTestCase
{
    #[Test]
    public function noOrderIsPlacedWhenSignNetCannotBeAsked(): void
    {
        $this->transport->queue(new TransportException('Operation timed out', true, timedOut: true));

        try {
            $this->import();
            self::fail('The import went ahead.');
        } catch (TransportException) {
            self::assertSame([], self::valuesOf('AddOrder'));
            self::assertFalse(PortalImport::isRunning());
        }
    }

    #[Test]
    public function aPortalThatHasAServiceIsNotImportedAgain(): void
    {
        $this->queuePortal();
        $imported = $this->import();
        $this->transport->queueData(self::portal());

        self::assertSame(
            sprintf('Service #%d manages this portal.', $imported->serviceId),
            $this->stopped()->getMessage(),
        );
    }

    #[Test]
    public function anAddressWhmcsCouldNotShowAsItIsStoredIsNotOrdered(): void
    {
        $this->transport->queueData(self::portal(['primaryHost' => '<b>x</b>.acme.test']));

        self::assertSame(
            'Sign.net gave this portal an address that is not valid. Contact Sign.net.',
            $this->stopped()->getMessage(),
        );
        self::assertSame([], self::valuesOf('AddOrder'));
    }

    #[Test]
    public function aClientWhoCannotOwnThePortalIsRefusedBeforeTheOrder(): void
    {
        Capsule::table('tblclients')->update(['lastname' => '']);
        $this->transport->queueData(self::portal(['owner' => null, 'memberCount' => 0]));

        try {
            $this->import($this->order(makesOwner: true));
            self::fail('The import went ahead.');
        } catch (InvalidOrderException) {
            self::assertSame([], self::valuesOf('AddOrder'));
        }
    }

    #[Test]
    public function oneImportRunsAtATime(): void
    {
        $this->queuePortal();
        $second = null;
        $this->whmcs->whileOrdering = function () use (&$second): void {
            $this->whmcs->whileOrdering = null;
            $second = $this->stopped()->getMessage();
        };

        $this->import();

        self::assertSame('Another import is still running. Try again in a few minutes.', $second);
        self::assertCount(1, self::valuesOf('AddOrder'));
        self::assertCount(1, $this->whmcs->orders);
    }

    #[Test]
    public function whatWhmcsRefusesToOrderImportsNothing(): void
    {
        $this->transport->queueData(self::portal());
        WhmcsFake::$apiHandlers['AddOrder'] = static fn (): array => [
            'result' => 'error',
            'message' => 'Unable to add order when client status is Closed',
        ];

        $stopped = $this->stopped();

        self::assertSame(
            'WHMCS did not place the order, so nothing was imported: Unable to add order when client status is Closed',
            $stopped->getMessage(),
        );
        self::assertNull($stopped->serviceId);
        self::assertSame([], (new ServiceRepository())->all());
    }

    #[Test]
    public function aServiceTheClientOrdersMeanwhileIsNotTakenForTheImports(): void
    {
        $this->transport->queueData(self::portal());
        WhmcsFake::$apiHandlers['AddOrder'] = function (): array {
            $this->clientOrdersTheSameProduct();

            return ['result' => 'error', 'message' => 'Something went wrong'];
        };

        self::assertStringStartsWith('WHMCS did not place the order', $this->stopped()->getMessage());
        self::assertSame([], self::valuesOf('UpdateClientProduct'));
        self::assertSame([], (new ServiceRepository())->all());
    }

    /**
     * @return iterable<string, array{bool}> Whether WHMCS made a service besides the client's own.
     */
    public static function ordersOfUnknownServices(): iterable
    {
        yield 'none' => [false];
        yield 'two' => [true];
    }

    #[Test]
    #[DataProvider('ordersOfUnknownServices')]
    public function itTouchesNoServiceWhenItCannotTellWhichOneTheOrderMade(bool $makesTwo): void
    {
        $this->transport->queueData(self::portal());
        $this->whmcs->makesNothing = !$makesTwo;
        $this->whmcs->whileOrdering = function () use ($makesTwo): void {
            if ($makesTwo) {
                $this->clientOrdersTheSameProduct();
            }
        };

        $reason = 'WHMCS took the order, but the import could not tell which service it made. Under Orders, look for '
            . 'the one whose service has the Domain or Portal address sign.acme.test, and cancel only that one before '
            . 'you try again.';
        self::assertSame($reason, $this->stopped()->getMessage());
        self::assertSame(
            ['Sign.net: the import of sign.acme.test stopped: ' . $reason],
            WhmcsFake::activityMessages(),
        );
        self::assertSame([], self::valuesOf('UpdateClientProduct'));
        self::assertSame([], self::valuesOf('AcceptOrder'));
        self::assertSame([], (new ServiceRepository())->all());
    }

    /**
     * @return iterable<string, array{string, string}> The call that fails, and what the administrator is told.
     */
    public static function stops(): iterable
    {
        yield 'accepting the order' => ['AcceptOrder', 'Order ID not found or Status not Pending'];
        yield 'linking the service' => ['ModuleCustom', 'That portal was deleted in Sign.net.'];
        yield 'setting the service\'s dates' => ['UpdateClientProduct', 'Service ID Not Found'];
    }

    #[Test]
    #[DataProvider('stops')]
    public function anImportThatStopsNamesWhatWasMadeAndLeavesItOnTheDashboard(string $command, string $reason): void
    {
        WhmcsFake::$apiHandlers[$command] = static fn (): array => ['result' => 'error', 'message' => $reason];
        $this->transport->queueData(self::portal());

        $stopped = $this->stopped();

        self::assertSame([$reason, 500], [$stopped->getMessage(), $stopped->orderId]);
        $link = (new ServiceRepository())->find((int) $stopped->serviceId);
        self::assertSame(
            [$this->serverId, R::HOST, null, ServiceLink::STATE_PENDING],
            [$link?->serverId, $link?->hostname, $link?->tenantId, $link?->state],
        );
        $items = (new AttentionList())->build([], []);
        self::assertCount(1, $items);
        self::assertSame(
            [$stopped->serviceId, 'Import not finished', [PortalImport::STOPPED]],
            [$items[0]->serviceId, $items[0]->problem, $items[0]->details],
        );
        self::assertSame([sprintf(
            'Sign.net: the import of %s stopped after WHMCS had made order #500 and service #%d: %s',
            R::HOST,
            $stopped->serviceId,
            $reason,
        )], WhmcsFake::activityMessages());
    }

    #[Test]
    public function theServiceSaysThatItIsBeingImportedBeforeAnythingIsDoneToIt(): void
    {
        $said = [];
        $update = WhmcsFake::$apiHandlers['UpdateClientProduct'];
        WhmcsFake::$apiHandlers['UpdateClientProduct'] = static function (array $values) use ($update, &$said): array {
            foreach ((new AttentionList())->build([], []) as $item) {
                $said[] = [$item->serviceId, $item->problem, $item->details];
            }

            return $update($values);
        };
        $this->queuePortal();

        $serviceId = $this->import()->serviceId;

        self::assertSame([$serviceId, 'Import not finished', [PortalImport::RUNNING]], $said[0] ?? null);
    }

    #[Test]
    public function whyItStoppedIsToldAlthoughTheServiceCannotSaySo(): void
    {
        WhmcsFake::$apiHandlers['AcceptOrder'] = static function (): array {
            Capsule::schema()->drop(Schema::SERVICES);

            return ['result' => 'error', 'message' => 'Busy'];
        };
        $this->transport->queueData(self::portal());

        self::assertSame('Busy', $this->stopped()->getMessage());
    }

    #[Test]
    public function theServiceHasItsDatesAndNamesThePortalBeforeTheOrderIsAccepted(): void
    {
        $order = WhmcsFake::$apiHandlers['AddOrder'];
        // WHMCS may not keep an address with a product that asks for no domain.
        WhmcsFake::$apiHandlers['AddOrder'] = static fn (array $values): array => $order(['domain' => ['']] + $values);
        WhmcsFake::$apiHandlers['AcceptOrder'] = static fn (): array => ['result' => 'error', 'message' => 'Busy'];
        $this->transport->queueData(self::portal());

        $serviceId = $this->stopped()->serviceId;

        $service = Rows::first(Capsule::table('tblhosting')->where('id', $serviceId)) ?? [];
        self::assertSame(
            [$this->dueDate, $this->dueDate, R::TENANT_ID, R::HOST],
            [$service['nextduedate'], $service['nextinvoicedate'], $service['username'], $service['domain']],
        );
    }

    #[Test]
    public function anImportThatStoppedIsDoneAgainOnceItsOrderIsCancelled(): void
    {
        $accept = WhmcsFake::$apiHandlers['AcceptOrder'];
        WhmcsFake::$apiHandlers['AcceptOrder'] = static fn (): array => ['result' => 'error', 'message' => 'Busy'];
        $this->transport->queueData(self::portal());
        $stopped = $this->stopped();
        $asked = count($this->transport->requests());

        // WHMCS's "Cancel Order" runs Terminate for the order's active services, whatever the product's setting.
        $answer = signnet_TerminateAccount($this->params([
            'serviceid' => $stopped->serviceId,
            'configoption3' => 'always',
        ]));
        Capsule::table('tblhosting')->where('id', $stopped->serviceId)->update(['domainstatus' => 'Cancelled']);

        self::assertSame('success', $answer);
        self::assertCount($asked, $this->transport->requests(), 'Sign.net was asked to delete something.');

        WhmcsFake::$apiHandlers['AcceptOrder'] = $accept;
        $this->queuePortal();
        $imported = $this->import();

        self::assertGreaterThan($stopped->serviceId, $imported->serviceId);
        self::assertSame([], (new AttentionList())->build([], []));
    }

    #[Test]
    public function linkingTheServiceByHandFinishesAnImportThatStopped(): void
    {
        $link = WhmcsFake::$apiHandlers['ModuleCustom'];
        WhmcsFake::$apiHandlers['ModuleCustom'] = static fn (): array => ['result' => 'error', 'message' => 'Busy'];
        $this->queuePortal();
        $stopped = $this->stopped();

        $answer = $link(['serviceid' => $stopped->serviceId, 'func_name' => 'linkPortal']);

        self::assertSame(['result' => 'success'], $answer);
        self::assertNull((new ServiceRepository())->findByTenant(R::TENANT_ID)?->lastError);
        self::assertSame([], (new AttentionList())->build([], []));
    }

    /**
     * @return iterable<string, array{\Closure(): array<string, mixed>}> How the call ends once the order is made.
     */
    public static function endsOfOrdering(): iterable
    {
        yield 'an error' => [static fn (): array => ['result' => 'error', 'message' => 'Something went wrong']];
        yield 'a crash' => [static fn (): array => throw new \RuntimeException('Something went wrong')];
    }

    /**
     * @param \Closure(): array<string, mixed> $end
     */
    #[Test]
    #[DataProvider('endsOfOrdering')]
    public function anErrorFromWhmcsIsReportedWithTheServiceItMadeAllTheSame(\Closure $end): void
    {
        $order = WhmcsFake::$apiHandlers['AddOrder'];
        WhmcsFake::$apiHandlers['AddOrder'] = static function (array $values) use ($order, $end): array {
            $order($values);

            return $end();
        };
        $this->transport->queueData(self::portal());

        $stopped = $this->stopped();

        self::assertSame('Something went wrong', $stopped->getMessage());
        self::assertSame($this->dueDate, self::nextInvoiceDate($stopped->serviceId), 'WHMCS would invoice it today.');
        self::assertSame([], self::valuesOf('AcceptOrder'));
    }

    #[Test]
    public function theServiceIsFoundThenByThePortalAddressToo(): void
    {
        WhmcsCatalogueSchema::insertCustomField($this->productId, 'Portal address');
        $order = WhmcsFake::$apiHandlers['AddOrder'];
        WhmcsFake::$apiHandlers['AddOrder'] = static function (array $values) use ($order): array {
            // WHMCS may not keep an address with a product that asks for no domain.
            $order(['domain' => ['']] + $values);

            return ['result' => 'error', 'message' => 'Something went wrong'];
        };
        $this->transport->queueData(self::portal());

        $stopped = $this->stopped();

        self::assertSame(['Something went wrong', 500], [$stopped->getMessage(), $stopped->orderId]);
        self::assertSame($this->dueDate, self::nextInvoiceDate($stopped->serviceId));
    }

    #[Test]
    public function anOrderWhmcsHoldsAsFraudIsNotAnAcceptedOne(): void
    {
        $order = WhmcsFake::$apiHandlers['AddOrder'];
        WhmcsFake::$apiHandlers['AddOrder'] = function (array $values) use ($order): array {
            $answer = $order($values);
            $this->whmcs->orders[$answer['orderid']] = 'Fraud';

            return $answer;
        };
        $this->transport->queueData(self::portal());

        self::assertSame('Order ID not found or Status not Pending', $this->stopped()->getMessage());
        self::assertSame([], self::valuesOf('ModuleCustom'));
    }

    #[Test]
    public function whmcsMayHaveSetTheDueDateAlthoughItAnswersAnError(): void
    {
        $update = WhmcsFake::$apiHandlers['UpdateClientProduct'];
        WhmcsFake::$apiHandlers['UpdateClientProduct'] = static function (array $values) use ($update): array {
            $update($values);

            return ['result' => 'error', 'message' => 'Something went wrong'];
        };
        $this->transport->queueData(self::portal());

        self::assertSame($this->dueDate, self::nextInvoiceDate($this->stopped()->serviceId));
    }

    #[Test]
    public function aServiceIdUsedBeforeKeepsTheOldServicesPortal(): void
    {
        $oldTenant = 'ffffffffffffffffffffffffffffffff';
        $this->insertService(orderId: 321);
        (new ServiceRepository())->save(new ServiceLink(
            self::SERVICE_ID,
            $this->serverId,
            $oldTenant,
            'old.acme.test',
            state: ServiceLink::STATE_ACTIVE,
        ));
        Capsule::table('tblhosting')->delete();
        Capsule::table('sqlite_sequence')->where('name', 'tblhosting')->update(['seq' => self::SERVICE_ID - 1]);
        $this->queuePortal();

        $stopped = $this->stopped();

        self::assertSame(self::SERVICE_ID, $stopped->serviceId);
        self::assertStringContainsString('click "Unlink (keeps the portal)"', $stopped->getMessage());
        self::assertSame(self::SERVICE_ID, (new ServiceRepository())->findByTenant($oldTenant)?->serviceId);
        self::assertSame($this->dueDate, self::nextInvoiceDate(self::SERVICE_ID), 'WHMCS would invoice it today.');
    }

    #[Test]
    public function aPortalAnotherServiceGotMeanwhileIsNotImported(): void
    {
        $accept = WhmcsFake::$apiHandlers['AcceptOrder'];
        WhmcsFake::$apiHandlers['AcceptOrder'] = function (array $order) use ($accept): array {
            $this->insertService(700, 'Active', 701);
            (new ServiceRepository())->save(
                new ServiceLink(700, $this->serverId, R::TENANT_ID, R::HOST, state: ServiceLink::STATE_ACTIVE),
            );

            return $accept($order);
        };
        $this->queuePortal();

        self::assertSame('That portal is linked to service #700.', $this->stopped()->getMessage());
    }

    #[Test]
    public function theServiceSaysThatItIsBeingImportedUnderItsLock(): void
    {
        $locks = new MysqlLocks();
        $this->whmcs->whileOrdering = static function () use ($locks): void {
            $locks->areHeldElsewhere = true;
        };
        $this->queuePortal();

        $stopped = $this->stopped();

        self::assertStringContainsString('still running', $stopped->getMessage());
        self::assertSame([], (new ServiceRepository())->all());
        self::assertSame($this->dueDate, self::nextInvoiceDate($stopped->serviceId), 'WHMCS would invoice it today.');
    }

    /**
     * What the client's own order from the client area leaves in WHMCS.
     */
    private function clientOrdersTheSameProduct(): void
    {
        Capsule::table('tblhosting')->insert([
            'userid' => self::CLIENT_ID,
            'orderid' => 900,
            'packageid' => $this->productId,
            'domain' => 'their-own.acme.test',
            'domainstatus' => 'Pending',
        ]);
    }

    private static function nextInvoiceDate(?int $serviceId): mixed
    {
        return Capsule::table('tblhosting')->where('id', $serviceId)->value('nextinvoicedate');
    }
}
