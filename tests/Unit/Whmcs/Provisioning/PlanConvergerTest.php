<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Provisioning;

use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Provisioning\AddonCatalogue;
use SignNet\Whmcs\Provisioning\DesiredPlan;
use SignNet\Whmcs\Provisioning\PlanConverger;
use SignNet\Whmcs\Provisioning\PlanException;

final class PlanConvergerTest extends ModuleTestCase
{
    private const ASSIGN_CALL = 'POST ' . R::LABEL . '/package';
    private const ATTACH_CALL = 'POST ' . R::LABEL . '/package/addons';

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

    #[Test]
    public function itKeepsAnAddonWhoseNewQuantityIsHeld(): void
    {
        $this->queueToken();
        $this->transport->queueData(R::addonList('add-1', 'SEATS5'));
        $this->transport->queueData(R::assignment('pkg-1', [
            ['addonId' => 'add-1', 'code' => 'SEATS5', 'quantity' => 2, 'subscriptionAddonId' => 'sa-1'],
        ]));
        $this->transport->queueData(['outcome' => 'Removed']);
        $this->transport->queueData(R::confirmationRequired('k-1'));
        $this->transport->queueData(R::attached('sa-2'));

        $result = $this->converger()->converge(R::TENANT_ID, new DesiredPlan('pkg-1', ['SEATS5' => 3]), false);

        self::assertFalse($result->isDone);
        $attachments = $this->requestsTo(self::ATTACH_CALL);
        self::assertCount(2, $attachments);
        self::assertSame(['addonId' => 'add-1', 'quantity' => 2], self::bodyOf($attachments[1]));
        self::assertContains('The portal keeps SEATS5 (x2) until the change is approved.', $result->notes);
    }

    #[Test]
    public function itDoesNotKeepAnAddonAlreadyReplacedBeforeTheHold(): void
    {
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::page('addons', [
            ['id' => 'add-1', 'code' => 'SEATS5'] + ApiFixtures::addonSummary(),
            ['id' => 'add-2', 'code' => 'DOCS'] + ApiFixtures::addonSummary(),
        ]));
        $this->transport->queueData(R::assignment('pkg-1', [
            ['addonId' => 'add-1', 'code' => 'SEATS5', 'quantity' => 2, 'subscriptionAddonId' => 'sa-1'],
        ]));
        $this->transport->queueData(['outcome' => 'Removed']);
        $this->transport->queueData(R::attached('sa-2'));
        $this->transport->queueData(R::confirmationRequired('k-1'));

        $result = $this->converger()->converge(
            R::TENANT_ID,
            new DesiredPlan('pkg-1', ['SEATS5' => 3, 'DOCS' => 1]),
            false,
        );

        self::assertFalse($result->isDone);
        self::assertCount(2, $this->requestsTo(self::ATTACH_CALL));
        self::assertSame(['Add-on SEATS5 goes from 2 to 3 by replacing its attachment.'], $result->notes);
    }

    #[Test]
    public function itKeepsAnAddonWhoseNewQuantityIsRefused(): void
    {
        $this->queueToken();
        $this->transport->queueData(R::addonList('add-1', 'SEATS5'));
        $this->transport->queueData(R::assignment('pkg-1', [
            ['addonId' => 'add-1', 'code' => 'SEATS5', 'quantity' => 2, 'subscriptionAddonId' => 'sa-1'],
        ]));
        $this->transport->queueData(['outcome' => 'Removed']);
        $this->transport->queueError(400, 'invalid_request');
        $this->transport->queueData(R::attached('sa-2'));

        try {
            $this->converger()->converge(R::TENANT_ID, new DesiredPlan('pkg-1', ['SEATS5' => 3]), false);
            self::fail('The refusal should have been reported.');
        } catch (PlanException $exception) {
            self::assertStringEndsWith('The portal keeps SEATS5 (x2) as it was.', $exception->getMessage());
        }

        $attachments = $this->requestsTo(self::ATTACH_CALL);
        self::assertCount(2, $attachments);
        self::assertSame(['addonId' => 'add-1', 'quantity' => 2], self::bodyOf($attachments[1]));
    }

    #[Test]
    public function itChangesOneAddonWhileThePortalKeepsAnArchivedOne(): void
    {
        $this->queueToken();
        $this->transport->queueData(ApiFixtures::page('addons', [
            ['id' => 'add-1', 'code' => 'SEATS5'] + ApiFixtures::addonSummary(),
            ['id' => 'add-2', 'code' => 'DOCS', 'isActive' => false] + ApiFixtures::addonSummary(),
        ]));
        $this->transport->queueData(R::assignment('pkg-1', [
            ['addonId' => 'add-1', 'code' => 'SEATS5', 'quantity' => 1, 'subscriptionAddonId' => 'sa-1'],
            ['addonId' => 'add-2', 'code' => 'DOCS', 'quantity' => 2, 'subscriptionAddonId' => 'sa-2'],
        ]));
        $this->transport->queueData(['outcome' => 'Removed']);
        $this->transport->queueData(R::attached('sa-3'));

        $result = $this->converger()->converge(
            R::TENANT_ID,
            new DesiredPlan('pkg-1', ['SEATS5' => 2, 'DOCS' => 2]),
            false,
        );

        self::assertTrue($result->isDone);
        $attachments = $this->requestsTo(self::ATTACH_CALL);
        self::assertCount(1, $attachments);
        self::assertSame(['addonId' => 'add-1', 'quantity' => 2], self::bodyOf($attachments[0]));
    }

    #[Test]
    public function itRefusesToAttachAnArchivedAddonBeforeChangingAnything(): void
    {
        $this->queueToken();
        $this->transport->queueData(R::addonList('add-1', 'SEATS5', false));
        $this->transport->queueData(R::assignment('pkg-1', [
            ['addonId' => 'add-1', 'code' => 'SEATS5', 'quantity' => 1, 'subscriptionAddonId' => 'sa-1'],
        ]));

        try {
            $this->converger()->converge(R::TENANT_ID, new DesiredPlan('pkg-1', ['SEATS5' => 2]), false);
            self::fail('An archived add-on should not be attached.');
        } catch (PlanException $exception) {
            self::assertSame('Add-on SEATS5 is archived in Sign.net.', $exception->getMessage());
        }

        self::assertSame([], $this->requestsTo('DELETE ' . R::LABEL . '/package/addons/sa-1'));
        self::assertSame([], $this->requestsTo(self::ATTACH_CALL));
    }

    private function converger(): PlanConverger
    {
        $client = ClientFactory::fromParams($this->params());

        return new PlanConverger($client, new AddonCatalogue($client));
    }
}
