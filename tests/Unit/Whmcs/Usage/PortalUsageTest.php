<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Usage;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Provisioning\ProductSettings;
use SignNet\Whmcs\Usage\UsageReader;
use WHMCS\Database\Capsule;

/**
 * What the service's pages show of what its portal used, and when that is read again or forgotten.
 */
final class PortalUsageTest extends UsageTestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../modules/servers/signnet/signnet.php';
    }

    #[Test]
    public function theServicePageSaysWhatThePortalUsedOfThePackageItHoldsNow(): void
    {
        $this->readUse(documents: 90, seats: 3);
        $this->transport->queueData(self::portalHolding([ItemCode::DOCUMENTS => 250, ItemCode::SEATS => 10]));

        $usage = signnet_AdminServicesTabFields($this->params())['Usage'];

        self::assertStringContainsString('<td>Documents</td><td>90</td><td>250</td><td>0</td><td>160</td>', $usage);
        self::assertStringContainsString('<td>Seats</td><td>3</td><td>10</td><td></td><td>7</td>', $usage);
    }

    #[Test]
    public function aNewPackageEndsWhatWasCarriedOverOnThePageAtOnce(): void
    {
        $this->queueToken();
        $held = [ItemCode::DOCUMENTS => 100, ItemCode::SEATS => 5];
        $this->transport->queueData(R::utilisation(
            [ItemCode::DOCUMENTS => 180, ItemCode::SEATS => 1],
            $held,
            [ItemCode::DOCUMENTS => 90],
        ));
        $this->transport->queueData(R::quota(allocatedInPeriod: $held));
        (new UsageReader($this->serverId))->refresh(UsageReader::HOURLY);
        $newPackage = ['allocated' => [ItemCode::DOCUMENTS => 150], 'assignedAt' => (time() + 5) * 1_000];
        $this->transport->queueData(R::label(['assignment' => $newPackage + ApiFixtures::assignment()]));

        self::assertStringContainsString(
            '<td>Documents</td><td>180</td><td>150</td><td>0</td>',
            signnet_AdminServicesTabFields($this->params())['Usage'],
        );
        $shown = $this->usageShownTo(ProductSettings::USAGE_SHOWN)['items'][0] ?? [];
        self::assertSame([180, 150, 0, 30], [$shown['used'], $shown['covered'], $shown['carried'], $shown['past']]);
    }

    #[Test]
    public function customersSeeItOnlyWhenTheProductShowsIt(): void
    {
        $this->readUse(documents: 90);
        $this->transport->queueData(self::portalHolding([ItemCode::DOCUMENTS => 100, ItemCode::SEATS => 5]));

        self::assertNull($this->usageShownTo(ProductSettings::USAGE_HIDDEN));
        foreach ([ProductSettings::USAGE_SHOWN, ProductSettings::USAGE_CHARGED] as $setting) {
            $usage = $this->usageShownTo($setting);
            self::assertIsArray($usage);
            self::assertSame(['Documents', 'Seats'], array_column($usage['items'], 'item'));
            self::assertTrue($usage['isRunningLow']);
        }
    }

    #[Test]
    public function refreshReadsItAgainAtMostOnceAMinute(): void
    {
        $this->readUse(documents: 90);
        $this->letAnHourPass();
        $this->transport->queueData(R::label());
        $this->queueUse(documents: 95);
        $this->transport->queueData(R::label());

        signnet_refresh($this->params());
        signnet_refresh($this->params());

        self::assertSame(95, self::kept()?->reading->used(ItemCode::DOCUMENTS));
        self::assertSame(0, $this->transport->pendingCount());
    }

    #[Test]
    public function refreshSucceedsWhenOnlyWhatThePortalsUsedCannotBeRead(): void
    {
        $this->queueToken();
        $this->transport->queueData(R::label());
        $this->transport->queueError(403, 'INSUFFICIENT_SCOPE');

        self::assertSame('success', signnet_refresh($this->params()));

        self::assertNull(self::kept());
    }

    #[Test]
    public function unlinkingForgetsIt(): void
    {
        $this->readUse(documents: 130);

        self::assertSame('success', signnet_unlinkPortal($this->params()));

        self::assertNull(self::kept());
    }

    #[Test]
    public function theNextServiceDoesNotPayForWhatADeletedOnesCustomerUsed(): void
    {
        $this->readUse(documents: 90);
        $this->readUse(documents: 130);
        self::assertSame(30, self::extraDocuments());
        Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->delete();
        $this->insertService(202, 'Active', 501);
        $this->transport->queueData(R::labels([R::TENANT_ID => R::HOST]));
        $this->transport->queueData(R::label());

        $linked = signnet_linkPortal($this->params(['serviceid' => 202, 'username' => R::TENANT_ID]));

        self::assertSame('success', $linked);
        self::assertNull(self::kept());
        self::assertSame(202, (new ServiceRepository())->findByTenant(R::TENANT_ID)?->serviceId);
    }

    /**
     * @return iterable<string, array{string, int, int}>
     */
    public static function servicesToLink(): iterable
    {
        yield 'sells what the portal holds' => ['pkg-1', 2, 10];
        yield 'sells another package' => ['pkg-2', 2, 0];
        yield 'sells more of an add-on' => ['pkg-1', 3, 0];
    }

    #[Test]
    #[DataProvider('servicesToLink')]
    public function aLinkedPortalIsCountedOnceItHoldsWhatItsServiceSells(string $package, int $addons, int $extra): void
    {
        $this->queueToken();
        self::assertSame('success', signnet_unlinkPortal($this->params()));
        $this->transport->queueData(R::labels([R::TENANT_ID => R::HOST]));
        $this->transport->queueData(R::label());
        $service = $this->params([
            'username' => R::TENANT_ID,
            'configoption1' => $package,
            'configoption4' => ProductSettings::USAGE_CHARGED,
            'configoptions' => ['addon_SEATS5' => (string) $addons],
        ]);
        self::assertSame('success', signnet_linkPortal($service));

        $this->readUse(documents: 120);
        $this->readUse(documents: 130);

        self::assertSame($extra, self::extraDocuments());
        self::assertSame($extra === 0, str_contains(
            signnet_AdminServicesTabFields($service)['Usage'],
            'Extra use is not counted for charging, because the portal does not hold what its service sells: click '
                . 'Apply plan to give it that.',
        ));
    }

    #[Test]
    public function aServiceWithoutAPortalShowsNone(): void
    {
        (new ServiceRepository())->save(new ServiceLink(self::SERVICE_ID, $this->serverId));

        self::assertArrayNotHasKey('Usage', signnet_AdminServicesTabFields($this->params()));
        self::assertNull($this->usageShownTo(ProductSettings::USAGE_SHOWN));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function usageShownTo(string $setting): ?array
    {
        return signnet_ClientArea(
            $this->params(['configoption4' => $setting]),
        )['templateVariables']['signnet']['usage'];
    }

    /**
     * @param array<string, int> $allocated
     *
     * @return array<string, mixed>
     */
    private static function portalHolding(array $allocated): array
    {
        return R::label(['assignment' => ['allocated' => $allocated] + ApiFixtures::assignment()]);
    }
}
