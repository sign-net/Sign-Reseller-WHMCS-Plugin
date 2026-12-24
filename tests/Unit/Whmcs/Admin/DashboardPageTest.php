<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Model\TenantStatus;
use SignNet\Tests\Support\SignNetResponses;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;

final class DashboardPageTest extends AdminPageTestCase
{
    #[Test]
    public function itShowsThePlanAndFlagsItemsRunningLowOrOverAllocated(): void
    {
        $this->queueToken();
        $this->transport->queueData(['items' => [
            self::quotaItem('documents', included: 1000, allocated: 950, remaining: 45, ownUsed: 3, labelsBeyond: 2),
            self::quotaItem('seats', included: 50, allocated: 60, remaining: -10, overAllocated: 10),
            self::quotaItem('notarizations', included: 200, allocated: 20, remaining: 180),
        ]] + ApiFixtures::quotaWithPlan());
        $this->transport->queueData(ApiFixtures::points([]));
        $this->transport->queueData(SignNetResponses::labels());

        $html = $this->get(['page' => 'dashboard']);

        self::assertStringContainsString('Plan: Reseller Pro (Monthly). This cycle began on 2025-09-16 (UTC).', $html);
        self::assertStringContainsString('Low: less than 10% left', $html);
        self::assertStringContainsString('Over-allocated by 10', $html);
        self::assertStringContainsString('<td>Documents</td><td>1000</td><td>950</td><td>5</td><td>45</td>', $html);
        self::assertStringContainsString('<td>Notarisations</td><td>200</td><td>20</td><td>0</td><td>180</td>', $html);
        self::assertStringContainsString('Remaining is what you can still promise to portals now.', $html);
        self::assertStringContainsString('lowers your bill only from the next cycle.', $html);
        self::assertStringContainsString('Used outside packages is what your own team used', $html);
        self::assertStringContainsString('Used counts documents and notarisations since the cycle began.', $html);
        self::assertStringContainsString('Nothing needs your attention.', $html);
        self::assertSame(
            [
                ...self::FIRST_CALLS,
                SignNetResponses::QUOTA_CALL,
                SignNetResponses::POINTS_CALL,
                'GET ' . SignNetResponses::LABELS,
            ],
            $this->calls(),
        );
    }

    /**
     * @param array<string, int|string> $item
     */
    #[Test]
    #[DataProvider('itemsAtTheirLimit')]
    public function itSaysWhatHappensPastTheAllowance(array $item, string $lastCells): void
    {
        $this->queueToken();
        $this->transport->queueData(['items' => [$item]] + ApiFixtures::quotaWithPlan());
        $this->transport->queueData(SignNetResponses::labels());

        self::assertStringContainsString($lastCells . '</td></tr>', $this->get(['page' => 'dashboard']));
    }

    /**
     * @return iterable<string, array{array<string, int|string>, string}>
     */
    public static function itemsAtTheirLimit(): iterable
    {
        $full = self::quotaItem('documents', included: 100, allocated: 100, remaining: 0);
        $notBilled = '<td>Not billed; Sign.net may refuse it</td>';
        yield 'billed past it' => [
            ['overageBundleSize' => 50] + $full,
            '<td>Billed in bundles of 50</td><td><span class="label label-warning">None left</span>',
        ];
        yield 'capped at it' => [
            ['overageBundleSize' => 0] + $full,
            $notBilled . '<td><span class="label label-warning">None left</span>',
        ];
        yield 'not said, as by an older Sign.net API' => [
            $full,
            '<td>12</td><td>—</td><td><span class="label label-warning">None left</span>',
        ];
        yield 'nothing included, but sold in bundles' => [
            ['used' => 0, 'overageBundleSize' => 10] + self::quotaItem('documents', 0, 0, 0),
            '<td>Documents</td><td>0</td><td>0</td><td>0</td><td>0</td><td>0</td><td>Billed in bundles of 10</td><td>',
        ];
        yield 'only included' => [
            ['used' => 0, 'overageBundleSize' => 0] + self::quotaItem('documents', 100, 0, 100),
            '<td>Documents</td><td>100</td><td>0</td><td>0</td><td>100</td><td>0</td>' . $notBilled . '<td>',
        ];
        yield 'only allocated' => [
            ['used' => 0, 'overageBundleSize' => 0] + self::quotaItem('documents', 0, 5, -5, overAllocated: 5),
            $notBilled . '<td><span class="label label-danger">Over-allocated by 5</span>',
        ];
        yield 'only used' => [
            ['overageBundleSize' => 0] + self::quotaItem('documents', 0, 0, 0),
            '<td>Documents</td><td>0</td><td>0</td><td>0</td><td>0</td><td>12</td>' . $notBilled . '<td>',
        ];
        yield 'only used outside packages' => [
            ['used' => 0, 'overageBundleSize' => 0] + self::quotaItem('seats', 0, 0, -1, overAllocated: 1, ownUsed: 1),
            $notBilled . '<td><span class="label label-danger">Over-allocated by 1</span>',
        ];
        yield 'nothing included, allocated or used' => [
            ['used' => 0, 'overageBundleSize' => 0] + self::quotaItem('documents', 0, 0, 0),
            '<td>Documents</td>' . str_repeat('<td>—</td>', 6) . '<td>Not in your plan',
        ];
    }

    #[Test]
    public function itSaysThatAPlanBilledOnceDoesNotRenew(): void
    {
        $this->queueToken();
        $this->transport->queueData([
            'subscription' => ['packageName' => 'Launch pack', 'billingCycle' => 'OneTime'],
        ] + ApiFixtures::quotaWithPlan());
        $this->transport->queueData(SignNetResponses::labels());

        $html = $this->get(['page' => 'dashboard']);

        self::assertStringContainsString(
            'Plan: Launch pack (One time). It began on 2025-09-16 (UTC) and does not renew.',
            $html,
        );
        self::assertStringContainsString('frees allowance at once but does not lower your bill.', $html);
        self::assertStringContainsString('Used counts documents and notarisations since the plan began.', $html);
        self::assertStringNotContainsString('cycle', $html);
    }

    #[Test]
    public function itShowsTheResellersPointsAndWhatLapsesSoon(): void
    {
        $inTwoDays = (time() + 2 * 86_400) * 1_000;
        $inAMonth = (time() + 30 * 86_400) * 1_000;
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::quotaWithPlan());
        $this->transport->queueData(ApiFixtures::points([
            ApiFixtures::pointsBucket('documents', 190, ['Grant' => 1000], 40, ['units' => 25, 'at' => $inAMonth]),
            ApiFixtures::pointsBucket('seats', 0, ['Grant' => 10]),
            ApiFixtures::pointsBucket('templates', -3, ['Grant' => 5]),
            ApiFixtures::pointsBucket('notarizations', 0),
        ], [
            ApiFixtures::pointsBucket('documents', 60, ['Transfer' => 50], 10, ['units' => 7, 'at' => $inTwoDays]),
        ]));
        $this->transport->queueData(SignNetResponses::labels());

        $html = $this->get([]);

        self::assertStringContainsString(sprintf(
            '<tr><td>Documents</td><td>190</td><td>1900</td><td>10</td><td>40, of which 25 lapse on %s</td>'
                . '<td><span class="label label-warning">Running low</span></td></tr>',
            gmdate('Y-m-d', intdiv($inAMonth, 1_000)),
        ), $html);
        self::assertStringContainsString('<td><span class="label label-danger">Overdrawn by 3</span></td>', $html);
        self::assertStringContainsString(
            '<tr><td>Notarisations</td><td>0</td><td>0</td><td>10</td><td>—</td>'
                . '<td><span class="label label-danger">Nothing left</span></td></tr>',
            $html,
        );
        self::assertStringContainsString(sprintf(
            'This lapses within 7 days:</p><table class="table table-striped"><thead><tr><th>Held by</th>'
                . '<th>Item</th><th>Units</th><th>Lapses on (UTC)</th></tr></thead><tbody><tr><td>sign.acme.test</td>'
                . '<td>Documents</td><td>7</td><td>%s</td></tr></tbody></table>',
            gmdate('Y-m-d', intdiv($inTwoDays, 1_000)),
        ), $html);
    }

    #[Test]
    public function itSaysWhenThePointsPoolIsNotOpenYet(): void
    {
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::quotaWithoutPlan());
        $this->transport->queueData(ApiFixtures::points([]));
        $this->transport->queueData(SignNetResponses::labels());

        $html = $this->get([]);

        self::assertStringContainsString('Your points pool opens when Sign.net puts you on a plan.', $html);
        self::assertStringNotContainsString('lapses within 7 days', $html);
        self::assertStringContainsString('No portal is running low on what its package gives.', $html);
    }

    #[Test]
    public function itShowsTheKeysEnvironmentAndScopesButNeverTheKey(): void
    {
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::quotaWithPlan());
        $this->transport->queueData(ApiFixtures::points([]));
        $this->transport->queueData(SignNetResponses::labels());

        $html = $this->get([]);

        self::assertStringContainsString('Environment: Test', $html);
        self::assertSame(3, substr_count($html, 'label-success">Granted'));
        self::assertStringNotContainsString(self::API_SECRET, $html);
        self::assertStringNotContainsString(self::ACCESS_TOKEN, $html);
    }

    #[Test]
    public function itFlagsScopesTheKeyLacks(): void
    {
        $this->transport->queueJson(200, [
            'access_token' => self::ACCESS_TOKEN,
            'token_type' => 'Bearer',
            'expires_in' => 3600,
            'scope' => 'reseller:read',
        ]);
        $this->transport->queueData(SignNetResponses::dashboard());
        $this->transport->queueData(ApiFixtures::quotaWithPlan());
        $this->transport->queueData(ApiFixtures::points([]));
        $this->transport->queueData(SignNetResponses::labels());

        $html = $this->get([]);

        self::assertSame(2, substr_count($html, 'label-danger">Missing'));
        self::assertStringContainsString('The key lacks reseller:provision, reseller:packages.', $html);
    }

    #[Test]
    public function itSaysWhenSignNetHasNotPutTheResellerOnAPlan(): void
    {
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::quotaWithoutPlan());
        $this->transport->queueData(ApiFixtures::points([]));
        $this->transport->queueData(SignNetResponses::labels());

        $html = $this->get([]);

        self::assertStringContainsString(
            'Sign.net has not put your account on a plan yet — packages cannot be assigned.',
            $html,
        );
    }

    #[Test]
    public function itListsWhatNeedsAttentionWithLinksToTheServices(): void
    {
        $this->insertService(self::SERVICE_ID, 'Active');
        (new ServiceRepository())->save(new ServiceLink(
            serviceId: self::SERVICE_ID,
            serverId: $this->serverId,
            tenantId: SignNetResponses::TENANT_ID,
            hostname: SignNetResponses::HOST,
            state: ServiceLink::STATE_ACTIVE,
        ));
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::quotaWithPlan());
        $this->transport->queueData(ApiFixtures::points([]));
        $this->transport->queueData(SignNetResponses::labels(
            [SignNetResponses::TENANT_ID => SignNetResponses::HOST],
            TenantStatus::SUSPENDED,
        ));

        $html = $this->get([]);

        self::assertStringContainsString('<a href="clientsservices.php?userid=7&amp;id=101">#101</a>', $html);
        self::assertStringContainsString('Suspended in Sign.net, Active in WHMCS', $html);
        self::assertStringContainsString(
            'Unless that was Sign.net, run Unsuspend there to open it again.',
            $html,
        );
    }

    #[Test]
    public function itDoesNotSayThatNothingNeedsAttentionWhenPortalsCouldNotBeRead(): void
    {
        $this->transport->queueJson(401, ['error' => 'invalid_client']);

        $html = $this->get([]);

        self::assertStringContainsString('Portals on the server Sign.net were not compared with Sign.net: ', $html);
        self::assertStringContainsString('Only what WHMCS knows was checked, and none of it needs your ', $html);
        self::assertStringNotContainsString('Nothing needs your attention.', $html);
    }

    #[Test]
    public function itStillShowsWhatWhmcsKnowsWhenSignNetRefusesTheKey(): void
    {
        $this->insertService(self::SERVICE_ID);
        (new ServiceRepository())->save(new ServiceLink(
            serviceId: self::SERVICE_ID,
            serverId: $this->serverId,
            packageState: ServiceLink::PACKAGE_HELD,
        ));
        $this->transport->queueJson(401, ['error' => 'invalid_client']);

        $html = $this->get([]);

        self::assertStringContainsString('Sign.net refused the API key.', $html);
        self::assertStringContainsString('Environment: Test', $html);
        self::assertStringContainsString('Portals on the server Sign.net were not compared with Sign.net: ', $html);
        self::assertStringContainsString('Order held: it would go over your Sign.net allowance', $html);
        self::assertSame([SignNetResponses::TOKEN_CALL], $this->calls());
    }

    /**
     * @return array<string, int|string>
     */
    private static function quotaItem(
        string $itemCode,
        int $included,
        int $allocated,
        int $remaining,
        int $overAllocated = 0,
        int $ownUsed = 0,
        int $labelsBeyond = 0,
    ): array {
        return [
            'itemCode' => $itemCode,
            'includedQty' => $included,
            'allocatedNow' => $allocated,
            'used' => 12,
            'ownUsed' => $ownUsed,
            'labelsBeyondAllocation' => $labelsBeyond,
            'remaining' => $remaining,
            'overAllocatedBy' => $overAllocated,
        ];
    }
}
