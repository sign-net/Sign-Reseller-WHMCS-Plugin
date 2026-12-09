<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Provisioning;

use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Provisioning\AddonCatalogue;
use SignNet\Whmcs\Provisioning\DesiredPlan;
use SignNet\Whmcs\Provisioning\PlanConverger;

final class PlanConvergerTest extends ModuleTestCase
{
    private const ASSIGN_CALL = 'POST ' . R::LABEL . '/package';

    #[Test]
    public function itConfirmsAgainWhenTheAllowanceMovedBeforeItsConfirmationArrived(): void
    {
        $this->queueToken();
        $this->transport->queueData(R::assignment(null));
        $this->transport->queueData(R::confirmationRequired('k-1'));
        // Sign.net refuses a key whose figures went stale, and asks again with a new one.
        $this->transport->queueData(R::confirmationRequired('k-2'));
        $this->transport->queueData(R::assigned());

        $result = $this->converger()->converge(R::TENANT_ID, new DesiredPlan('pkg-1'), true);

        self::assertTrue($result->isDone);
        $assignments = $this->requestsTo(self::ASSIGN_CALL);
        self::assertCount(3, $assignments);
        self::assertSame(['packageId' => 'pkg-1', 'confirmationKey' => 'k-2'], self::bodyOf($assignments[2]));
    }

    #[Test]
    public function itStillHoldsWhenTheProductDoesNotConfirm(): void
    {
        $this->queueToken();
        $this->transport->queueData(R::assignment(null));
        $this->transport->queueData(R::confirmationRequired('k-1'));

        $result = $this->converger()->converge(R::TENANT_ID, new DesiredPlan('pkg-1'), false);

        self::assertFalse($result->isDone);
        self::assertCount(1, $this->requestsTo(self::ASSIGN_CALL));
    }

    private function converger(): PlanConverger
    {
        $client = ClientFactory::fromParams($this->params());

        return new PlanConverger($client, new AddonCatalogue($client));
    }
}
