<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Exception\TransportException;
use SignNet\ResellerApi\Model\TenantStatus;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsSchema;
use SignNet\Whmcs\Db\Schema;
use WHMCS\Database\Capsule;

/**
 * How often the client area and the service page ask Sign.net about a portal, above all while
 * reading it fails: every order this WHMCS sends shares the same rate limits.
 */
final class PortalCacheTest extends ModuleTestCase
{
    private const READ = 'GET ' . R::LABEL;
    /** The key of another reseller account, on another server record. */
    private const OTHER_KEY = 'snk_test_0123456789abcdef0123456789abcdef_0th3r0th3r0th3r';

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../modules/servers/signnet/signnet.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->usageWasJustRead();
        $this->insertService(self::SERVICE_ID, 'Active');
        $this->linkPortal();
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function momentsAnotherViewOpens(): iterable
    {
        yield 'before the first replaces what is remembered' => [2];
        yield 'before the first stores what it read' => [3];
    }

    #[Test]
    #[DataProvider('momentsAnotherViewOpens')]
    public function twoViewsAtOnceBothShowThePortal(int $statement): void
    {
        $this->queueToken();
        $this->transport->queueData(R::label());
        $this->transport->queueData(R::label());
        $second = [];
        $this->justBeforeStatement($statement, $this->portalCacheKey(), function () use (&$second): void {
            $second = signnet_AdminServicesTabFields($this->params());
        });

        $first = $this->clientArea();

        self::assertStringStartsWith('Ann Lee &lt;owner@acme.test&gt;', $second['Owner'] ?? '');
        self::assertFalse($first['loadFailed']);
        self::assertSame([...self::FIRST_CALLS, self::READ, self::READ], $this->calls());
        self::assertFalse($this->clientArea()['loadFailed'], 'One of the two answers is remembered.');
        self::assertSame([...self::FIRST_CALLS, self::READ, self::READ], $this->calls());
    }

    #[Test]
    public function aPortalThatCannotBeRememberedIsShownAllTheSame(): void
    {
        Schema::ensure();
        Capsule::schema()->drop(Schema::CACHE);
        $this->queueToken();
        $this->transport->queueData(R::label());
        $this->transport->queueData(R::label());

        self::assertFalse($this->clientArea()['loadFailed']);
        self::assertStringStartsWith(
            'Ann Lee &lt;owner@acme.test&gt;',
            signnet_AdminServicesTabFields($this->params())['Owner'] ?? '',
        );
    }

    #[Test]
    public function aPortalDeletedOutsideWhmcsIsAskedAboutOnce(): void
    {
        $this->queueToken();
        $this->transport->queueError(404, 'account_gone');

        $this->openThePagesAgainAndAgain();

        self::assertSame([...self::FIRST_CALLS, self::READ], $this->calls());
        self::assertSame(['deleted', false], [$this->clientArea()['state'], $this->clientArea()['loadFailed']]);
        self::assertStringContainsString(
            'Deleted',
            signnet_AdminServicesTabFields($this->params())['Portal status'],
        );
    }

    #[Test]
    public function aPortalOfAnotherResellerIsNotAskedAboutAgainForAMinute(): void
    {
        $this->queueToken();
        $this->transport->queueError(403, 'forbidden');
        $this->transport->queueData(R::dashboard());

        $this->openThePagesAgainAndAgain();
        $this->secondsPass(50);
        $this->openThePagesAgainAndAgain();

        self::assertSame([...self::FIRST_CALLS, self::READ, R::DASHBOARD_CALL], $this->calls());
        self::assertStringContainsString(
            'unlink it from its service',
            signnet_AdminServicesTabFields($this->params())['Portal status'],
        );
        self::assertSame('unavailable', $this->clientArea()['state'], 'Its customer is not told it was deleted.');

        $this->secondsPass(20);
        $this->transport->queueData(R::label());
        $this->openThePagesAgainAndAgain();

        self::assertFalse($this->clientArea()['loadFailed'], 'The key was put right.');
    }

    #[Test]
    public function aServiceMovedToAnotherServerShowsWhatThatServersKeyIsTold(): void
    {
        $this->queueToken();
        $this->transport->queueData(R::label());
        $this->clientArea();
        $moved = $this->params([
            'serverid' => WhmcsSchema::insertServer(self::OTHER_KEY, self::API_HOST),
            'serverpassword' => self::OTHER_KEY,
        ]);
        $this->queueToken();
        $this->transport->queueError(403, 'forbidden');
        $this->transport->queueData(R::dashboard());

        self::assertStringContainsString(
            'not in the reseller account',
            signnet_AdminServicesTabFields($moved)['Portal status'],
        );

        $calls = $this->calls();
        self::assertFalse($this->clientArea()['loadFailed'], 'Moved back, it shows what its own server was told.');
        self::assertSame($calls, $this->calls());
    }

    /**
     * @return iterable<string, array{array<string, string>, int}>
     */
    public static function rateLimits(): iterable
    {
        yield 'Retry-After of two minutes' => [['Retry-After' => '120'], 120];
        yield 'no Retry-After' => [[], 60];
        yield 'Retry-After under a minute' => [['Retry-After' => '5'], 60];
        yield 'Retry-After of a day' => [['Retry-After' => '86400'], 3_600];
    }

    /**
     * @param array<string, string> $headers
     */
    #[Test]
    #[DataProvider('rateLimits')]
    public function aRateLimitedReadWaitsAsLongAsSignNetAsksWithinReason(array $headers, int $wait): void
    {
        $this->queueToken();
        $this->transport->queueError(429, 'too_many_requests', $headers);

        $this->openThePagesAgainAndAgain();
        $this->secondsPass($wait - 10);
        $this->openThePagesAgainAndAgain();

        self::assertSame([...self::FIRST_CALLS, self::READ], $this->calls());

        $this->secondsPass(20);
        $this->transport->queueData(R::label());
        $this->openThePagesAgainAndAgain();

        self::assertSame([...self::FIRST_CALLS, self::READ, self::READ], $this->calls());
        self::assertFalse($this->clientArea()['loadFailed']);
    }

    /**
     * @return iterable<string, array{int|null}>
     */
    public static function failedReads(): iterable
    {
        yield 'a server error' => [503];
        yield 'no answer' => [null];
    }

    #[Test]
    #[DataProvider('failedReads')]
    public function aReadThatFailedIsNotRepeatedForAMinute(?int $status): void
    {
        $this->queueToken();
        $this->queueFailedRead($status);

        $this->openThePagesAgainAndAgain();
        $this->secondsPass(50);
        $this->openThePagesAgainAndAgain();

        self::assertSame([...self::FIRST_CALLS, self::READ, self::READ, self::READ], $this->calls());

        $this->secondsPass(20);
        $this->transport->queueData(R::label());
        $this->openThePagesAgainAndAgain();

        self::assertSame([...self::FIRST_CALLS, self::READ, self::READ, self::READ, self::READ], $this->calls());
    }

    #[Test]
    public function aRefusalForAnAdministratorToFixIsAskedAboutAgain(): void
    {
        $this->queueToken();
        $this->transport->queueError(403, 'insufficient_scope');
        $this->transport->queueData(R::label());

        signnet_AdminServicesTabFields($this->params());
        $fields = signnet_AdminServicesTabFields($this->params());

        self::assertStringStartsWith('Ann Lee &lt;owner@acme.test&gt;', $fields['Owner']);
        self::assertSame([...self::FIRST_CALLS, self::READ, self::READ], $this->calls());
    }

    #[Test]
    public function theServicePageExplainsARememberedFailureWithoutAskingAgain(): void
    {
        $this->queueToken();
        $this->transport->queueError(429, 'too_many_requests', ['Retry-After' => '120']);
        $this->clientArea();

        $status = signnet_AdminServicesTabFields($this->params())['Portal status'];

        self::assertStringContainsString('Unavailable', $status);
        self::assertStringContainsString(
            'Sign.net is rate limiting these requests; try again in 120 seconds. (request ',
            $status,
        );
        self::assertSame([...self::FIRST_CALLS, self::READ], $this->calls());
    }

    /**
     * @return iterable<string, array{callable-string, list<string>}>
     */
    public static function commandsThatReadThePortal(): iterable
    {
        yield 'Refresh from Sign.net' => ['signnet_refresh', [self::READ]];
        yield 'Check again' => ['signnet_checkDomain', [self::READ]];
        yield 'Resend owner invite' => [
            'signnet_resendOwnerInvite',
            [self::READ, 'POST ' . R::LABEL . '/users/u-owner/invite'],
        ];
    }

    /**
     * @param callable-string $command
     * @param list<string> $calls
     */
    #[Test]
    #[DataProvider('commandsThatReadThePortal')]
    public function theNextPageShowsWhatACommandReadOfThePortal(string $command, array $calls): void
    {
        $this->queueToken();
        $this->transport->queueData(R::label());
        $this->transport->queueData(['status' => 'sent']);

        self::assertSame('success', $command($this->params()));

        self::assertFalse($this->clientArea()['loadFailed']);
        self::assertSame([...self::FIRST_CALLS, ...$calls], $this->calls());
    }

    /**
     * @param callable-string $command
     * @param list<string> $calls
     */
    #[Test]
    #[DataProvider('commandsThatReadThePortal')]
    public function aCommandAsksSignNetWhateverAPageWasTold(string $command, array $calls): void
    {
        $this->queueToken();
        $this->transport->queueError(429, 'too_many_requests', ['Retry-After' => '600']);
        $this->clientArea();
        $this->transport->queueData(R::label());
        $this->transport->queueData(['status' => 'sent']);

        self::assertSame('success', $command($this->params()));

        self::assertFalse($this->clientArea()['loadFailed'], 'The failure is forgotten.');
        self::assertSame([...self::FIRST_CALLS, self::READ, ...$calls], $this->calls());
    }

    /**
     * @return iterable<string, array{callable-string, list<array<string, mixed>>, list<string>}>
     */
    public static function commandsThatChangeThePortal(): iterable
    {
        $planCheck = [[R::assignment()], ['GET ' . R::LABEL . '/package']];
        yield 'Create' => ['signnet_CreateAccount', ...$planCheck];
        yield 'Upgrade/Downgrade' => ['signnet_ChangePackage', ...$planCheck];
        yield 'Apply plan' => ['signnet_applyPlan', ...$planCheck];
        yield 'Approve over-allowance & retry' => ['signnet_approveOverAllowance', ...$planCheck];
        yield 'Suspend' => ['signnet_SuspendAccount', [R::label()], ['POST ' . R::LABEL . '/suspend']];
        $active = R::label(['status' => 'Active', 'suspendedAt' => null, 'suspendedBy' => null]);
        yield 'Unsuspend' => ['signnet_UnsuspendAccount', [$active], [self::READ]];

        $attach = 'POST ' . R::LABEL . '/domain/attach';
        $attached = ['attached' => true, 'verified' => false, 'records' => [], 'note' => null];
        yield 'Retry domain attach' => ['signnet_retryDomainAttach', [['domainSetup' => $attached]], [$attach]];
        yield 'Check again, for an address that is not attached yet' => [
            'signnet_checkDomain',
            [R::label(['domainSetup' => ['attached' => false] + $attached]), ['domainSetup' => $attached]],
            [self::READ, $attach],
        ];
    }

    /**
     * @param callable-string $command
     * @param list<array<string, mixed>> $answers Sign.net's to the command.
     * @param list<string> $calls The command's.
     */
    #[Test]
    #[DataProvider('commandsThatChangeThePortal')]
    public function theNextPageReadsAgainAPortalACommandChanged(string $command, array $answers, array $calls): void
    {
        $this->queueToken();
        foreach ([R::label(), ...$answers, R::label()] as $answer) {
            $this->transport->queueData($answer);
        }
        $this->clientArea();

        self::assertSame('success', $command($this->params()));

        self::assertFalse($this->clientArea()['loadFailed']);
        self::assertSame([...self::FIRST_CALLS, self::READ, ...$calls, self::READ], $this->calls());
    }

    /**
     * A change of plan that breaks off can leave the portal with part of it.
     */
    #[Test]
    public function theNextPageReadsAgainAPortalACommandFailedOn(): void
    {
        $this->queueToken();
        $this->transport->queueData(R::label());
        $this->clientArea();
        $this->queueFailedRead(null);
        $this->transport->queueData(R::label(['assignment' => null]));

        self::assertStringStartsWith('Could not reach Sign.net', signnet_ChangePackage($this->params()));

        self::assertStringContainsString(
            'The portal holds no package.',
            signnet_AdminServicesTabFields($this->params())['Package'],
        );
        $planCheck = 'GET ' . R::LABEL . '/package';
        self::assertSame(
            [...self::FIRST_CALLS, self::READ, $planCheck, $planCheck, $planCheck, self::READ],
            $this->calls(),
        );
    }

    #[Test]
    public function theNextPageReadsAgainAPortalACommandWasRefusedFor(): void
    {
        $suspendedBy = static fn (string $whom): array => R::label(['suspendedBy' => $whom]);
        $this->queueToken();
        $this->transport->queueData($suspendedBy(TenantStatus::SUSPENDED_BY_RESELLER));
        $this->clientArea();
        $this->transport->queueData($suspendedBy(TenantStatus::SUSPENDED_BY_PLATFORM));
        $this->transport->queueData($suspendedBy(TenantStatus::SUSPENDED_BY_PLATFORM));

        self::assertStringContainsString(
            'Only Sign.net can lift this suspension',
            signnet_UnsuspendAccount($this->params()),
        );

        self::assertStringContainsString(
            'only Sign.net can lift it',
            signnet_AdminServicesTabFields($this->params())['Portal status'],
        );
    }

    #[Test]
    public function unlinkingAndLinkingAgainAsksAtOnce(): void
    {
        $this->queueToken();
        $this->transport->queueError(429, 'too_many_requests', ['Retry-After' => '600']);
        $this->clientArea();
        $this->transport->queueData(R::labels([R::TENANT_ID => R::HOST]));
        $this->transport->queueData(R::label());

        self::assertSame('success', signnet_unlinkPortal($this->params()));
        self::assertSame('success', signnet_linkPortal($this->params(['username' => R::TENANT_ID])));

        self::assertFalse($this->clientArea()['loadFailed']);
        self::assertSame(
            [...self::FIRST_CALLS, self::READ, 'GET ' . R::LABELS, self::READ],
            $this->calls(),
            'Linking reads the portal to name its owner, and the next view shows what it read.',
        );
    }

    /**
     * A read Sign.net fails, every attempt of it: one, and the two retries a read is given.
     */
    private function queueFailedRead(?int $status): void
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            if ($status === null) {
                $this->transport->queue(new TransportException('Connection refused', false, 'req-' . $attempt));
            } else {
                $this->transport->queueError($status, 'unavailable');
            }
        }
    }

    private function openThePagesAgainAndAgain(): void
    {
        for ($view = 0; $view < 3; $view++) {
            $this->clientArea();
            signnet_AdminServicesTabFields($this->params());
        }
    }

    /**
     * @return array<string, mixed> The client area's template variables.
     */
    private function clientArea(): array
    {
        $variables = signnet_ClientArea($this->params())['templateVariables'];
        self::assertIsArray($variables);
        self::assertIsArray($variables['signnet']);

        return $variables['signnet'];
    }

    /**
     * Brings everything the plugin cached $seconds closer to expiring, as that much time passing would.
     */
    private function secondsPass(int $seconds): void
    {
        Capsule::table(Schema::CACHE)->decrement('expires_at', $seconds);
    }
}
