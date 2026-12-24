<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Model\BillingCycle;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses;
use SignNet\Whmcs\Admin\PlanCycle;
use SignNet\Whmcs\Admin\SignNetServer;

final class PlanCycleTest extends ModuleTestCase
{
    #[Test]
    #[DataProvider('explanations')]
    public function itSaysWhenAPortalsQuantitiesRenew(?string $plan, string $given): void
    {
        self::assertSame(
            'Documents and notarisations are given ' . $given . ', whatever billing cycle the package has. Seats and '
            . 'templates are how many a portal may have at once.',
            $this->planCycle($plan)->explanation('package'),
        );
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function explanations(): iterable
    {
        yield 'a plan with a cycle' => [
            BillingCycle::ANNUAL,
            'for each cycle of your own Sign.net plan, which is billed annually',
        ];
        yield 'a plan billed once' => [
            BillingCycle::ONE_TIME,
            'once and never renew, because your own Sign.net plan is billed once',
        ];
        yield 'no plan' => [null, 'for each cycle of your own Sign.net plan'];
    }

    #[Test]
    #[DataProvider('mismatches')]
    public function itWarnsWhenSomethingIsBilledOnAnotherCycleThanThePlan(
        string $plan,
        string $what,
        string $cycle,
        string $warning,
    ): void {
        self::assertSame(
            '<div class="alert alert-warning">' . $warning . '</div>',
            $this->planCycle($plan)->mismatch($what, $cycle, ['documents' => '100', 'seats' => '5']),
        );
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function mismatches(): iterable
    {
        yield 'a monthly package on an annual plan' => [
            BillingCycle::ANNUAL,
            'package',
            BillingCycle::MONTHLY,
            'This package is billed monthly, but your own Sign.net plan is billed annually. A portal gets the '
                . 'package&#039;s documents and notarisations once for each cycle of your plan, so set how many it '
                . 'should have for that whole cycle.',
        ];
        yield 'a one-time package on a monthly plan' => [
            BillingCycle::MONTHLY,
            'package',
            BillingCycle::ONE_TIME,
            'This package is billed once, but your own Sign.net plan is billed monthly. A portal gets the '
                . 'package&#039;s documents and notarisations once for each cycle of your plan, so set how many it '
                . 'should have for that whole cycle.',
        ];
        yield 'a monthly add-on on a plan billed once' => [
            BillingCycle::ONE_TIME,
            'add-on',
            BillingCycle::MONTHLY,
            'This add-on is billed monthly, but your own Sign.net plan is billed once. A portal gets the '
                . 'add-on&#039;s documents and notarisations once, and they never renew.',
        ];
    }

    #[Test]
    public function itDoesNotWarnWhenBothAreBilledAlike(): void
    {
        $planCycle = $this->planCycle(BillingCycle::ANNUAL);

        self::assertSame('', $planCycle->mismatch('package', BillingCycle::ANNUAL, ['documents' => '100']));
    }

    #[Test]
    public function itDoesNotWarnOfSeatsAndTemplatesWhichDoNotRenew(): void
    {
        $planCycle = $this->planCycle(BillingCycle::ANNUAL);

        self::assertSame('', $planCycle->mismatch('add-on', BillingCycle::MONTHLY, [
            'documents' => '',
            'seats' => '5',
            'templates' => '2',
            'notarizations' => '0',
        ]));
        self::assertNotSame('', $planCycle->mismatch('add-on', BillingCycle::MONTHLY, ['notarizations' => '1']));
    }

    #[Test]
    public function itNamesNoCycleWhenSignNetDoesNotAnswer(): void
    {
        $this->queueToken();
        $this->transport->queueError(503, 'SERVICE_UNAVAILABLE');
        $planCycle = PlanCycle::read(new SignNetServer($this->serverId));

        self::assertStringContainsString(
            'for each cycle of your own Sign.net plan, whatever billing cycle the add-on has.',
            $planCycle->explanation('add-on'),
        );
        self::assertSame('', $planCycle->mismatch('add-on', BillingCycle::MONTHLY, ['documents' => '100']));
    }

    private function planCycle(?string $billingCycle): PlanCycle
    {
        $plan = $billingCycle === null ? null : ['packageName' => 'Reseller Pro', 'billingCycle' => $billingCycle];
        $this->queueToken();
        $this->transport->queueData(['subscription' => $plan] + SignNetResponses::quota());

        return PlanCycle::read(new SignNetServer($this->serverId));
    }
}
