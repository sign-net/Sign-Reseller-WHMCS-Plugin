<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Provisioning;

use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\RateLimitedException;
use SignNet\ResellerApi\Exception\TransportException;
use SignNet\ResellerApi\Http\Response;
use SignNet\Tests\Support\FakeAllowance;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Provisioning\AddonCatalogue;
use SignNet\Whmcs\Provisioning\Allowance;
use SignNet\Whmcs\Provisioning\ConvergeResult;
use SignNet\Whmcs\Provisioning\DesiredPlan;
use SignNet\Whmcs\Provisioning\OverAllowance;
use SignNet\Whmcs\Provisioning\PlanConverger;
use SignNet\Whmcs\Provisioning\PlanException;
use SignNet\Whmcs\Support\ActivityLog;

/**
 * The changes run against a Sign.net that counts the allowance itself (FakeAllowance).
 */
final class PlanConvergerTest extends ModuleTestCase
{
    private const PACKAGE = R::LABEL . '/package';
    private const ASSIGN = 'POST ' . self::PACKAGE;
    private const UNASSIGN = 'DELETE ' . self::PACKAGE;
    private const ATTACH = 'POST ' . self::PACKAGE . '/addons';

    private const PACKAGES = [
        'SMALL' => ['documents' => 100, 'seats' => 5],
        'LARGE' => ['documents' => 200, 'seats' => 10],
        'SEATLESS' => ['documents' => 300],
    ];
    private const ADDONS = ['SEATS5' => ['seats' => 5], 'DOCS50' => ['documents' => 50]];

    #[Test]
    public function itHoldsJustTheChangesThatDoNotFitAndLeavesThosePortalsAlone(): void
    {
        mt_srand(20261224);
        $held = 0;
        for ($case = 1; $case <= 400; $case++) {
            $portal = self::randomPortal();
            $wanted = self::randomPlan();
            $over = $portal->excessOf($wanted->packageId, $wanted->addonQuantities);
            $before = $portal->plan();

            $result = $this->converge($portal, $wanted);

            $about = sprintf('Case %d: %s to %s.', $case, json_encode($before), json_encode($wanted));
            self::assertSame($over === [], $result->isDone, $about);
            self::assertSame($over, self::excess($result), $about);
            if ($over === []) {
                self::assertSame([$wanted->packageId, self::some($wanted->addonQuantities)], $portal->plan(), $about);
                continue;
            }
            $held++;
            self::assertSame($before, $portal->plan(), $about);
            self::assertSame([], $portal->changes(), $about);
            self::assertTrue($this->converge($portal, $wanted, OverAllowance::upTo($over))->isDone, $about);
            self::assertSame([], $portal->excessOf($wanted->packageId, $wanted->addonQuantities), $about);
        }
        self::assertGreaterThan(50, $held, 'Enough of the cases go past the allowance.');
        self::assertLessThan(350, $held, 'Enough of the cases fit.');
    }

    #[Test]
    public function aPortalCanTakeTheLastOfTheAllowanceWhateverItUsed(): void
    {
        // Sign.net asks to confirm this one: it counts the 4 seats in use against the 5 left, and then the 10 wanted.
        $portal = new FakeAllowance(['documents' => 200, 'seats' => 10], ['seats' => 4], self::PACKAGES, [], 'SMALL');

        self::assertTrue($this->converge($portal, new DesiredPlan('LARGE'))->isDone);
        self::assertSame(['LARGE', []], $portal->plan());
        self::assertCount(2, array_keys($portal->changes(), self::ASSIGN, true), 'Asked, and confirmed.');
        self::assertSame([], self::notes('Confirmed past'), 'It does not go past the allowance.');
    }

    #[Test]
    public function aChangePastTheAllowanceNamesAllThatIsShortAndWhatThePortalKeeps(): void
    {
        $portal = new FakeAllowance(['documents' => 210, 'seats' => 14], [], self::PACKAGES, self::ADDONS, 'SMALL');

        $result = $this->converge($portal, new DesiredPlan('LARGE', ['SEATS5' => 1, 'DOCS50' => 1]));

        self::assertSame(
            'documents: 250 needed, 210 left (40 over); seats: 15 needed, 14 left (1 over)',
            Allowance::describe($result->shortfalls),
        );
        self::assertSame('The portal keeps SMALL as it is meanwhile.', $result->meanwhile);
        self::assertSame([], $portal->changes());
    }

    #[Test]
    public function anApprovalCoversOnlyTheFiguresThatWereApproved(): void
    {
        $portal = new FakeAllowance(['documents' => 200, 'seats' => 8], [], self::PACKAGES, [], 'SMALL');

        $large = new DesiredPlan('LARGE');

        self::assertFalse($this->converge($portal, $large, OverAllowance::upTo(['seats' => 1]))->isDone);
        self::assertSame(['SMALL', []], $portal->plan());

        self::assertTrue($this->converge($portal, $large, OverAllowance::upTo(['seats' => 2]))->isDone);
        self::assertSame(
            ['Sign.net: Confirmed past your Sign.net allowance: seats: 10 needed, 8 left (2 over) (service #101)'],
            self::notes('Confirmed past'),
        );
    }

    #[Test]
    public function aSwapSomeoneElseLeftNoRoomForPutsTheOldPlanBack(): void
    {
        $portal = new FakeAllowance(
            ['documents' => 200, 'seats' => 10],
            [],
            self::PACKAGES,
            self::ADDONS,
            'SMALL',
            ['DOCS50' => 1],
        );
        $portal->intercept = static function (string $call, \Closure $answer) use ($portal): Response {
            if ($call === self::UNASSIGN) {
                $portal->takeElsewhere('seats', 3);
            }

            return $answer();
        };

        $result = $this->converge($portal, new DesiredPlan('LARGE'));

        self::assertSame('seats: 10 needed, 7 left (3 over)', Allowance::describe($result->shortfalls));
        self::assertSame(
            'The new package could not be assigned, so SMALL was put back with its add-ons.',
            $result->meanwhile,
        );
        self::assertSame(['SMALL', ['DOCS50' => 1]], $portal->plan());
    }

    #[Test]
    public function aRefusedSwapPutsBackEveryAddonAsThePortalHeldIt(): void
    {
        $portal = self::portalWithAddons(['SEATS5' => 2, 'DOCS50' => 1]);
        $portal->intercept = self::refusing(self::ASSIGN, 'PACKAGE_INACTIVE');

        $message = $this->failure($portal, new DesiredPlan('LARGE', ['SEATS5' => 3]));

        self::assertStringStartsWith(
            'The new package could not be assigned, so SMALL was put back with its add-ons. The Sign.net package '
                . 'set on this product is archived.',
            $message,
        );
        self::assertSame(
            ['SMALL', ['DOCS50' => 1, 'SEATS5' => 2]],
            $portal->plan(),
            'The add-on WHMCS sells, and the one attached in Sign.net.',
        );
    }

    #[Test]
    public function anAddonThatCannotComeBackIsNamedAndTheRestDo(): void
    {
        $portal = self::portalWithAddons(['SEATS5' => 2, 'DOCS50' => 1]);
        $refuseAddon = self::refusing(self::ATTACH, 'ADDON_INACTIVE');
        $refusePackage = self::refusing(self::ASSIGN, 'PACKAGE_INACTIVE');
        $portal->intercept = static fn (string $call, \Closure $answer): Response => $refusePackage(
            $call,
            static fn (): Response => $refuseAddon($call, $answer),
        );

        $message = $this->failure($portal, new DesiredPlan('LARGE'));

        self::assertStringStartsWith(
            'The new package could not be assigned, so SMALL was put back, but attaching SEATS5 (x2) to it again '
                . 'failed: the add-on is archived in Sign.net. ',
            $message,
        );
        self::assertSame(['SMALL', ['DOCS50' => 1]], $portal->plan());
    }

    #[Test]
    public function aRateLimitEndsPuttingAddonsBack(): void
    {
        $portal = self::portalWithAddons(['SEATS5' => 2, 'DOCS50' => 1]);
        $refusePackage = self::refusing(self::ASSIGN, 'PACKAGE_INACTIVE');
        $portal->intercept = static fn (string $call, \Closure $answer): Response => $call === self::ATTACH
            ? self::limited(300)
            : $refusePackage($call, $answer);

        $message = $this->failure($portal, new DesiredPlan('LARGE'));

        self::assertStringStartsWith(
            'The new package could not be assigned, so SMALL was put back, but attaching SEATS5 (x2), DOCS50 (x1) '
                . 'to it again failed: Sign.net is rate limiting these requests; try again in 300 seconds.',
            $message,
        );
        self::assertCount(
            1,
            array_keys($portal->changes(), self::ATTACH, true),
            'Sign.net would refuse the rest too.',
        );
    }

    #[Test]
    public function noAddonIsAttachedWhenTheOldPackageCannotBePutBack(): void
    {
        $portal = self::portalWithAddons(['SEATS5' => 2]);
        $portal->intercept = static fn (string $call, \Closure $answer): Response => $call === self::ASSIGN
            ? self::refusal('PACKAGE_INACTIVE')
            : $answer();

        $message = $this->failure($portal, new DesiredPlan('LARGE'));

        self::assertStringStartsWith(
            'The new package could not be assigned, and putting SMALL back failed too, so the portal holds no '
                . 'package: the package is archived in Sign.net. ',
            $message,
        );
        self::assertSame([self::UNASSIGN, self::ASSIGN, self::ASSIGN], $portal->changes());
    }

    #[Test]
    public function aPackagePutBackWithOtherQuantitiesIsReported(): void
    {
        $portal = new FakeAllowance(['documents' => 200, 'seats' => 10], [], self::PACKAGES, [], 'SMALL');
        $portal->changePackage('SMALL', ['documents' => 20, 'seats' => 5]);
        $portal->intercept = self::refusing(self::ASSIGN, 'PACKAGE_INACTIVE');

        $message = $this->failure($portal, new DesiredPlan('LARGE'));

        self::assertStringStartsWith(
            'The new package could not be assigned, so SMALL was put back. It gives what the package gives today, '
                . 'which is not what the portal had (documents: 20, not 100). ',
            $message,
        );
    }

    #[Test]
    public function aSwapThatLosesAnAddonSaysWhichOne(): void
    {
        $portal = self::portalWithAddons(['SEATS5' => 2]);
        $portal->intercept = self::refusing(self::ATTACH, 'ADDON_INACTIVE');

        $message = $this->failure($portal, new DesiredPlan('LARGE', ['SEATS5' => 2]));

        self::assertStringStartsWith(
            'The portal is on its new package, but without SEATS5 (x2). An add-on this product sells is archived in '
                . 'Sign.net.',
            $message,
        );
        self::assertSame(['LARGE', []], $portal->plan());
    }

    #[Test]
    public function anAddonWhoseNewQuantityIsRefusedComesBackAsItWas(): void
    {
        $portal = self::portalWithAddons(['SEATS5' => 2]);
        $portal->intercept = self::refusing(self::ATTACH, 'INVALID_QUANTITY');

        $message = $this->failure($portal, new DesiredPlan('SMALL', ['SEATS5' => 3]));

        self::assertStringStartsWith('The portal keeps SEATS5 (x2) as it was. Sign.net refused', $message);
        self::assertSame(['SMALL', ['SEATS5' => 2]], $portal->plan());
    }

    #[Test]
    public function anAddonAlreadyReplacedStaysWhenAnotherOneIsRefused(): void
    {
        $portal = self::portalWithAddons(['SEATS5' => 2]);
        $attached = 0;
        $portal->intercept = static function (string $call, \Closure $answer) use (&$attached): Response {
            return $call === self::ATTACH && ++$attached === 2 ? self::refusal('ADDON_INACTIVE') : $answer();
        };

        $message = $this->failure($portal, new DesiredPlan('SMALL', ['SEATS5' => 3, 'DOCS50' => 1]));

        self::assertStringStartsWith('The portal is without DOCS50 (x1). An add-on this product sells', $message);
        self::assertSame(['SMALL', ['SEATS5' => 3]], $portal->plan());
    }

    #[Test]
    public function aSwapWaitsOutARateLimit(): void
    {
        $portal = self::portalWithAddons([]);
        $portal->intercept = self::limitedOnce(self::ASSIGN, 41);

        self::assertTrue($this->converge($portal, new DesiredPlan('LARGE', ['SEATS5' => 1]))->isDone);
        self::assertSame(['LARGE', ['SEATS5' => 1]], $portal->plan());
        self::assertSame([42_000], $this->sleeper->sleeps());
    }

    #[Test]
    public function aSwapStopsWaitingForARateLimitThatKeepsComingBack(): void
    {
        $portal = self::portalWithAddons([]);
        $refusals = 5;
        $portal->intercept = static function (string $call, \Closure $answer) use (&$refusals): Response {
            return $call === self::ASSIGN && $refusals-- > 0 ? self::limited(9) : $answer();
        };

        $this->failure($portal, new DesiredPlan('LARGE'));

        self::assertSame([10_000, 10_000], $this->sleeper->sleeps());
    }

    #[Test]
    public function aRateLimitThatLastsLongerIsReportedOnceTheOldPackageCouldNotComeBack(): void
    {
        $portal = self::portalWithAddons([]);
        $portal->intercept = static fn (string $call, \Closure $answer): Response => $call === self::ASSIGN
            ? self::limited(300)
            : $answer();

        $message = $this->failure($portal, new DesiredPlan('LARGE'));

        self::assertStringStartsWith(
            'The new package could not be assigned, and putting SMALL back failed too, so the portal holds no '
                . 'package: Sign.net is rate limiting these requests; try again in 300 seconds.',
            $message,
        );
        self::assertSame([], $this->sleeper->sleeps());
    }

    #[Test]
    public function aRunThatHasTakenNothingAwayDoesNotWait(): void
    {
        $portal = self::portalWithAddons([]);
        $portal->intercept = self::limitedOnce('GET ' . self::PACKAGE, 41);

        try {
            $this->converge($portal, new DesiredPlan('LARGE'));
            self::fail('The rate limit should have been reported.');
        } catch (RateLimitedException) {
            self::assertSame([], $this->sleeper->sleeps());
            self::assertSame([], $portal->changes());
        }
    }

    #[Test]
    public function aSwapGoesOnAfterTheAnswerThatThePackageIsAssignedWasLost(): void
    {
        $portal = self::portalWithAddons([]);
        $portal->intercept = self::losingTheAnswerTo(self::ASSIGN);

        self::assertTrue($this->converge($portal, new DesiredPlan('LARGE', ['SEATS5' => 1]))->isDone);
        self::assertSame(['LARGE', ['SEATS5' => 1]], $portal->plan());
        self::assertSame([self::UNASSIGN, self::ASSIGN, self::ATTACH], $portal->changes(), 'Nothing is done twice.');
    }

    #[Test]
    public function aChangeGoesOnAfterTheAnswerThatAnAddonIsAttachedWasLost(): void
    {
        $portal = self::portalWithAddons([]);
        $portal->intercept = self::losingTheAnswerTo(self::ATTACH);

        self::assertTrue($this->converge($portal, new DesiredPlan('SMALL', ['SEATS5' => 1, 'DOCS50' => 1]))->isDone);
        self::assertSame(['SMALL', ['DOCS50' => 1, 'SEATS5' => 1]], $portal->plan());
        self::assertSame([self::ATTACH, self::ATTACH], $portal->changes(), 'Nothing is done twice.');
    }

    #[Test]
    public function aSwapGoesOnAfterTheAnswerThatTheOldPackageEndedWasLost(): void
    {
        $portal = self::portalWithAddons([]);
        $portal->intercept = self::losingTheAnswerTo(self::UNASSIGN);

        self::assertTrue($this->converge($portal, new DesiredPlan('LARGE'))->isDone);
        self::assertSame([self::UNASSIGN, self::ASSIGN], $portal->changes());
    }

    #[Test]
    public function aSwapSignNetStopsAnsweringSaysThePortalMayBeWithoutPartOfItsPlan(): void
    {
        $portal = self::portalWithAddons([]);
        $portal->intercept = static fn (string $call, \Closure $answer): Response => $call === self::ASSIGN
            ? throw new TransportException('The connection timed out.', true)
            : $answer();

        self::assertStringStartsWith(
            'Sign.net stopped answering while the portal\'s plan was being changed, so the portal may be without '
                . 'part of it. Once Sign.net answers again, run the command again.',
            $this->failure($portal, new DesiredPlan('LARGE')),
        );
    }

    #[Test]
    public function anAddonAlreadyRemovedInSignNetIsNoReasonToStop(): void
    {
        $portal = self::portalWithAddons(['SEATS5' => 2]);
        $portal->intercept = static function (string $call, \Closure $answer): Response {
            $answered = $answer();

            return str_starts_with($call, 'DELETE ') ? self::refusal('ADDON_NOT_FOUND') : $answered;
        };

        self::assertTrue($this->converge($portal, new DesiredPlan('SMALL', ['SEATS5' => 3]))->isDone);
        self::assertSame(['SMALL', ['SEATS5' => 3]], $portal->plan());
    }

    #[Test]
    public function anArchivedAddonThePortalKeepsIsNoReasonToStop(): void
    {
        $portal = self::portalWithAddons(['SEATS5' => 1, 'DOCS50' => 2]);
        $portal->archive('DOCS50');

        $result = $this->converge($portal, new DesiredPlan('SMALL', ['SEATS5' => 2, 'DOCS50' => 2]));

        self::assertTrue($result->isDone);
        self::assertSame(['SMALL', ['DOCS50' => 2, 'SEATS5' => 2]], $portal->plan());
    }

    #[Test]
    public function anArchivedAddonIsNotAttachedAndNothingElseIsTouched(): void
    {
        $portal = self::portalWithAddons(['SEATS5' => 1]);
        $portal->archive('SEATS5');

        self::assertSame(
            'Add-on SEATS5 is archived in Sign.net.',
            $this->failure($portal, new DesiredPlan('LARGE', ['SEATS5' => 2])),
        );
        self::assertSame([], $portal->changes());
    }

    #[Test]
    public function anAddonOfAnotherResellerAccountIsNamedAndNothingIsTouched(): void
    {
        $portal = self::portalWithAddons([]);

        self::assertSame(
            'The product sells add-on SMS100, which is not in the reseller account the server\'s API key belongs to. '
            . 'Check its "addon_SMS100" configurable option.',
            $this->failure($portal, new DesiredPlan('LARGE', ['SMS100' => 1])),
        );
        self::assertSame([], $portal->changes());
    }

    #[Test]
    public function aNewPortalGetsTheLastOfTheAllowanceThoughItsOwnerHasASeatAlready(): void
    {
        $portal = new FakeAllowance(['documents' => 200, 'seats' => 15], [], self::PACKAGES, self::ADDONS, null);
        $order = new DesiredPlan('LARGE', ['SEATS5' => 1, 'DOCS50' => 0]);

        self::assertSame([], $this->converger($portal)->checkOrder($order, OverAllowance::none()));
        // Sign.net makes the portal with its owner before it assigns the package.
        $portal->use('seats', 1);
        self::assertTrue(
            $this->converger($portal)->complete(R::TENANT_ID, $order, false, OverAllowance::none())->isDone,
        );
        self::assertSame(['LARGE', ['SEATS5' => 1]], $portal->plan());
    }

    #[Test]
    public function aNewPortalLacksWhatSomeoneElseTookMeanwhile(): void
    {
        $portal = new FakeAllowance(['documents' => 200, 'seats' => 15], [], self::PACKAGES, self::ADDONS, 'LARGE');
        $portal->takeElsewhere('seats', 2);

        $result = $this->converger($portal)
            ->complete(R::TENANT_ID, new DesiredPlan('LARGE', ['SEATS5' => 1]), true, OverAllowance::none());

        self::assertSame('seats: 15 needed, 13 left (2 over)', Allowance::describe($result->shortfalls));
        self::assertSame('The portal is without SEATS5 (x1).', $result->meanwhile);
        self::assertSame(['LARGE', []], $portal->plan());
    }

    #[Test]
    public function itAsksAgainAboutAnAllowanceThatKeepsMovingAndThenHolds(): void
    {
        $portal = new FakeAllowance(['documents' => 500, 'seats' => 4], [], self::PACKAGES, [], null);
        $portal->intercept = static function (string $call, \Closure $answer) use ($portal): Response {
            if ($call === self::ASSIGN) {
                $portal->takeElsewhere('seats', 1);
            }

            return $answer();
        };

        $result = $this->converge($portal, new DesiredPlan('LARGE'), OverAllowance::any());

        self::assertFalse($result->isDone);
        self::assertSame([self::ASSIGN, self::ASSIGN, self::ASSIGN], $portal->changes());
    }

    private function converge(FakeAllowance $portal, DesiredPlan $plan, ?OverAllowance $limit = null): ConvergeResult
    {
        return $this->converger($portal)->converge(R::TENANT_ID, $plan, $limit ?? OverAllowance::none());
    }

    private function converger(FakeAllowance $portal): PlanConverger
    {
        ClientFactory::useTestDoubles($portal, $this->sleeper);
        $client = ClientFactory::fromParams($this->params());

        return new PlanConverger(
            $client,
            new AddonCatalogue($client),
            new ActivityLog(self::SERVICE_ID, self::CLIENT_ID),
            $this->sleeper,
        );
    }

    private function failure(FakeAllowance $portal, DesiredPlan $plan): string
    {
        try {
            $this->converge($portal, $plan);
        } catch (PlanException $exception) {
            return $exception->getMessage();
        } catch (ApiException $exception) {
            self::fail('The plan should have explained: ' . $exception->getMessage());
        }
        self::fail('The change should not have gone through.');
    }

    /**
     * A portal on SMALL, of a reseller with room for any plan here.
     *
     * @param array<string, int> $addons Add-on id => quantity it holds.
     */
    private static function portalWithAddons(array $addons): FakeAllowance
    {
        return new FakeAllowance(
            ['documents' => 500, 'seats' => 50],
            [],
            self::PACKAGES,
            self::ADDONS,
            'SMALL',
            $addons,
        );
    }

    /** A portal on a random plan, of a reseller with a random part of the allowance left. */
    private static function randomPortal(): FakeAllowance
    {
        $packageId = [null, 'SMALL', 'LARGE', 'SEATLESS'][mt_rand(0, 3)];

        return new FakeAllowance(
            ['documents' => mt_rand(-50, 600), 'seats' => mt_rand(-5, 40)],
            ['documents' => mt_rand(0, 1) * mt_rand(0, 400), 'seats' => mt_rand(0, 25)],
            self::PACKAGES,
            self::ADDONS,
            $packageId,
            $packageId === null ? [] : self::some(['SEATS5' => mt_rand(0, 3), 'DOCS50' => mt_rand(0, 3)]),
        );
    }

    /**
     * @param array<string, int> $addons Add-on id => quantity.
     *
     * @return array<string, int> Without the add-ons of which there are none.
     */
    private static function some(array $addons): array
    {
        return array_filter($addons, static fn (int $quantity): bool => $quantity > 0);
    }

    private static function randomPlan(): DesiredPlan
    {
        return new DesiredPlan(
            ['SMALL', 'LARGE', 'SEATLESS'][mt_rand(0, 2)],
            ['DOCS50' => mt_rand(0, 3), 'SEATS5' => mt_rand(0, 3)],
        );
    }

    /**
     * @return array<string, int>
     */
    private static function excess(ConvergeResult $result): array
    {
        $excess = [];
        foreach ($result->shortfalls as $shortfall) {
            $excess[$shortfall->itemCode] = $shortfall->excess;
        }
        ksort($excess);

        return $excess;
    }

    /**
     * @return \Closure(string, \Closure(): Response): Response
     */
    private static function refusing(string $refused, string $code): \Closure
    {
        $asked = 0;

        return static function (string $call, \Closure $answer) use ($refused, $code, &$asked): Response {
            return $call === $refused && ++$asked === 1 ? self::refusal($code) : $answer();
        };
    }

    /**
     * @return \Closure(string, \Closure(): Response): Response
     */
    private static function limitedOnce(string $limited, int $seconds): \Closure
    {
        $asked = 0;

        return static function (string $call, \Closure $answer) use ($limited, $seconds, &$asked): Response {
            return $call === $limited && ++$asked === 1 ? self::limited($seconds) : $answer();
        };
    }

    /**
     * @return \Closure(string, \Closure(): Response): Response
     */
    private static function losingTheAnswerTo(string $lost): \Closure
    {
        $asked = 0;

        return static function (string $call, \Closure $answer) use ($lost, &$asked): Response {
            $answered = $answer();
            if ($call === $lost && ++$asked === 1) {
                throw new TransportException('The connection timed out.', true);
            }

            return $answered;
        };
    }

    private static function limited(int $seconds): Response
    {
        return new Response(429, ['Retry-After' => (string) $seconds], '{"error":"Too many requests."}');
    }

    private static function refusal(string $code): Response
    {
        return new Response(
            400,
            ['Content-Type' => 'application/json'],
            json_encode(['status' => 'Err', 'error' => ['code' => $code]], JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return list<string>
     */
    private static function notes(string $containing): array
    {
        return array_values(array_filter(
            WhmcsFake::activityMessages(),
            static fn (string $message): bool => str_contains($message, $containing),
        ));
    }
}
