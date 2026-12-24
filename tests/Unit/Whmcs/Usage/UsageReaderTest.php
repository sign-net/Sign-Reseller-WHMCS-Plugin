<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Usage;

use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Exception\TransportException;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Whmcs\Db\Cache;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Hooks\HourlyUsage;
use SignNet\Whmcs\Module\ServerModule;
use SignNet\Whmcs\Provisioning\ProductSettings;
use SignNet\Whmcs\Usage\UsageReader;
use WHMCS\Database\Capsule;

final class UsageReaderTest extends UsageTestCase
{
    #[Test]
    public function itKeepsWhatThePortalUsed(): void
    {
        $this->readUse(documents: 40, seats: 3);

        $kept = self::kept();
        self::assertNotNull($kept);
        self::assertSame(40, $kept->reading->used(ItemCode::DOCUMENTS));
        self::assertSame(100, $kept->reading->covered(ItemCode::DOCUMENTS));
        self::assertSame(3, $kept->reading->used(ItemCode::SEATS));
        self::assertEqualsWithDelta(time(), $kept->reading->readAt, 5);
        self::assertSame([...self::FIRST_CALLS, R::UTILISATION_CALL, R::QUOTA_CALL], $this->calls());
    }

    #[Test]
    public function theCronReadsEachServerOnceAnHour(): void
    {
        $this->queueUse(documents: 40);

        (new HourlyUsage())->read();
        (new HourlyUsage())->read();

        self::assertCount(1, $this->requestsTo(R::UTILISATION_CALL));
    }

    #[Test]
    public function theNextCronRunReadsAgainWhatACommandChanged(): void
    {
        $this->readUse(documents: 95);
        $this->transport->queueData(R::assignment());
        self::assertSame('success', ServerModule::changePackage($this->params()));
        $bigger = [ItemCode::DOCUMENTS => 500, ItemCode::SEATS => 5];
        $this->transport->queueData(R::utilisation([ItemCode::DOCUMENTS => 95], $bigger));
        $this->transport->queueData(R::quota(allocatedInPeriod: $bigger));

        (new HourlyUsage())->read();

        self::assertSame(500, self::kept()?->reading->covered(ItemCode::DOCUMENTS));
    }

    #[Test]
    public function theCronReadsNoDisabledServer(): void
    {
        Capsule::table('tblservers')->update(['disabled' => 1]);

        (new HourlyUsage())->read();

        self::assertSame([], $this->calls());
    }

    #[Test]
    public function aFailedReadKeepsWhatWasKeptAndIsNotTriedAgainAtOnce(): void
    {
        $this->readUse(documents: 40);
        $this->letAnHourPass();
        $this->transport->queueError(400, 'INVALID_QUERY');
        $reader = new UsageReader($this->serverId);

        $reader->refresh(UsageReader::HOURLY);
        $reader->refresh(0);

        self::assertCount(2, $this->requestsTo(R::UTILISATION_CALL));
        self::assertSame(40, self::kept()?->reading->used(ItemCode::DOCUMENTS));
        self::assertSame([], WhmcsFake::$activity, 'The module log has the failed call.');
    }

    #[Test]
    public function aSlowAnswerHoldsUpTheCronOnlyBriefly(): void
    {
        $this->queueToken();
        $timedOut = new TransportException('Operation timed out', true, timedOut: true);
        $this->transport->queue($timedOut, $timedOut);

        (new UsageReader($this->serverId))->refresh(UsageReader::HOURLY);

        self::assertCount(1, $this->requestsTo(R::UTILISATION_CALL), 'It is asked for once.');
        self::assertSame(10, $this->transport->lastRequest()->timeoutSeconds);
    }

    #[Test]
    public function itWaitsAsLongAsSignNetAsksWhenRateLimited(): void
    {
        $this->queueToken();
        $this->transport->queueJson(429, ['error' => 'Too many requests'], ['Retry-After' => '1800']);

        (new UsageReader($this->serverId))->refresh(UsageReader::HOURLY);

        $remembered = Cache::get('usage-read:' . $this->serverId);
        self::assertEqualsWithDelta(time() + 1_800, $remembered['retryAt'] ?? 0, 5);
    }

    #[Test]
    public function aServerThatCannotBeUsedStopsNoOther(): void
    {
        $broken = ['id' => 0, 'type' => 'signnet', 'hostname' => '', 'password' => encrypt('not a key')];
        Capsule::table('tblservers')->insert($broken);
        $this->queueUse(documents: 40);

        (new HourlyUsage())->read();

        self::assertSame(40, self::kept()?->reading->used(ItemCode::DOCUMENTS));
        self::assertSame([], WhmcsFake::$activity);
    }

    #[Test]
    public function itKeepsNothingOfAPortalNoServiceManages(): void
    {
        $links = new ServiceRepository();
        $links->save(new ServiceLink(
            self::SERVICE_ID,
            $this->serverId,
            R::TENANT_ID,
            R::HOST,
            state: ServiceLink::STATE_TERMINATED,
            createdAt: 1,
        ));

        $this->readUse(documents: 40);

        self::assertNull(self::kept());
    }

    #[Test]
    public function itKeepsNothingWhenTheCycleEndedBetweenTheTwoAnswers(): void
    {
        $this->queueToken();
        $this->transport->queueData(R::utilisation(['documents' => 40]));
        $quota = R::quota();
        $quota['window'] = ['from' => 1, 'to' => 2];
        $this->transport->queueData($quota);

        (new UsageReader($this->serverId))->refresh(UsageReader::HOURLY);

        self::assertNull(self::kept());
    }

    #[Test]
    public function itCountsExtraUseOnlyOnceTheResellerChoseToChargeForIt(): void
    {
        $this->chooseUsage(ProductSettings::USAGE_SHOWN);
        $this->readUse(documents: 130, seats: 7);
        self::assertSame(0, self::extraDocuments());
        self::assertSame(0, self::kept()?->extra->of(ItemCode::SEATS));

        $this->chooseUsage(ProductSettings::USAGE_CHARGED);
        $this->readUse(documents: 131, seats: 7);
        self::assertSame(0, self::extraDocuments(), 'What was used before is never charged.');
        self::assertSame(2, self::kept()?->extra->of(ItemCode::SEATS));

        $this->readUse(documents: 135);
        self::assertSame(4, self::extraDocuments());

        $this->chooseUsage(ProductSettings::USAGE_HIDDEN);
        $this->readUse(documents: 140);
        self::assertSame(0, self::extraDocuments());
    }

    #[Test]
    public function itCountsNoExtraUseWhileAnUpgradeWaitsForApproval(): void
    {
        $this->readUse(documents: 90);
        $links = new ServiceRepository();
        $link = $links->find(self::SERVICE_ID);
        self::assertNotNull($link);
        $links->save($link->with(['packageState' => ServiceLink::PACKAGE_HELD]));

        $this->readUse(documents: 120);

        self::assertSame(0, self::extraDocuments());
        self::assertSame(120, self::kept()?->reading->used(ItemCode::DOCUMENTS));
    }

    #[Test]
    public function itCountsNoExtraUseOfAPortalThatHoldsNoPackage(): void
    {
        $this->readUse(documents: 90);
        $this->letAnHourPass();
        $this->transport->queueData(R::utilisation([ItemCode::DOCUMENTS => 130], []));
        $this->transport->queueData(R::quota(allocatedInPeriod: [ItemCode::DOCUMENTS => 100]));

        (new UsageReader($this->serverId))->refresh(UsageReader::HOURLY);

        self::assertSame(130, self::kept()?->reading->used(ItemCode::DOCUMENTS));
        self::assertSame(0, self::extraDocuments());
    }
}
