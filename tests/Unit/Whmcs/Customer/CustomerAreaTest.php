<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Customer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\Customer\CustomerArea;
use SignNet\Whmcs\Customer\CustomerRequest;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Provisioning\ProductSettings;
use WHMCS\User\Client;
use WHMCS\User\User;

/**
 * The People page of service 101, whose package gives 20 seats.
 */
final class CustomerAreaTest extends ModuleTestCase
{
    private const MEMBERS_CALL = 'GET ' . R::LABEL . '/members';
    private const PAGE = ['customAction' => 'people'];
    private const ADA = [
        'token' => WhmcsFake::TOKEN,
        'do' => 'add',
        'first_name' => 'Ada',
        'last_name' => 'O&#039;Neil',
        'email' => 'ada@acme.test',
    ];

    private string $peopleSetting = ProductSettings::PEOPLE_WITHIN_SEATS;

    protected function setUp(): void
    {
        parent::setUp();
        WhmcsFake::$client = new Client(self::CLIENT_ID, 70);
        WhmcsFake::$user = new User(70);
    }

    #[Test]
    public function itOffersThePeoplePageOnlyWhereTheProductDoes(): void
    {
        self::assertSame(['people'], $this->area()->offered());

        $this->peopleSetting = ProductSettings::PEOPLE_HIDDEN;
        self::assertSame([], $this->area()->offered());
        self::assertNull($this->area()->page(new CustomerRequest('GET', self::PAGE, [])));
    }

    #[Test]
    public function itAddsNobodyBeforeThePortalsAddressWorks(): void
    {
        self::assertSame([], $this->area(isLive: false)->offered());
    }

    #[Test]
    #[DataProvider('portalsNobodyUsesNow')]
    public function onlyAPortalItsCustomerCanUseHasPages(?string $whmcsStatus, string $portalStatus): void
    {
        $link = new ServiceLink(self::SERVICE_ID, $this->serverId, R::TENANT_ID, R::HOST, 'Acme Sign');
        $label = PrivateLabel::fromArray(R::label(['status' => $portalStatus]));

        self::assertNull(CustomerArea::of($this->params(), $link, $label, $whmcsStatus));
        self::assertNull(CustomerArea::of($this->params(), $link, null, 'Active'));
        self::assertNull(CustomerArea::of($this->params(), null, null, 'Active'));
    }

    /**
     * @return iterable<string, array{string|null, string}> WHMCS's status for the service, and Sign.net's.
     */
    public static function portalsNobodyUsesNow(): iterable
    {
        yield 'suspended in Sign.net' => ['Active', 'Suspended'];
        yield 'suspended in WHMCS' => ['Suspended', 'Active'];
        yield 'terminated in WHMCS' => ['Terminated', 'Active'];
        yield 'not in WHMCS any more' => [null, 'Active'];
    }

    #[Test]
    public function itOffersNothingToAUserWhoMayNotManageTheProduct(): void
    {
        WhmcsFake::$user = new User(71);

        self::assertSame([], $this->area()->offered());
        self::assertNull($this->area()->page(new CustomerRequest('POST', self::PAGE, self::ADA)));
        self::assertSame([], $this->transport->requests());
    }

    #[Test]
    public function itLeavesTheOverviewWhenNoPageIsAskedFor(): void
    {
        self::assertNull($this->area()->page(new CustomerRequest('GET', [], [])));
        self::assertNull($this->area()->page(new CustomerRequest('GET', ['customAction' => '../people'], [])));
    }

    #[Test]
    public function itListsThePeopleOnThePortal(): void
    {
        $this->queueToken();
        $this->transport->queueData(['members' => [
            ApiFixtures::user(['id' => 'u-0', 'role' => 'owner', 'firstName' => 'Ada', 'lastName' => 'Lovelace']),
            ApiFixtures::user(),
        ]]);

        $page = $this->area()->page(new CustomerRequest('GET', self::PAGE, []));

        self::assertNotNull($page);
        self::assertSame('templates/people.tpl', $page['tabOverviewReplacementTemplate']);
        self::assertFileExists(__DIR__ . '/../../../../modules/servers/signnet/templates/people.tpl');
        $view = $page['templateVariables']['signnet'];
        self::assertSame([
            [
                'id' => 'u-0',
                'name' => 'Ada Lovelace',
                'email' => 'member@acme.test',
                'role' => 'Owner',
                'canRemove' => false,
            ],
            [
                'id' => 'u-1',
                'name' => 'Bo Chan',
                'email' => 'member@acme.test',
                'role' => 'Member',
                'canRemove' => true,
            ],
        ], $view['people']);
        self::assertSame(20, $view['seats']);
        self::assertTrue($view['hasSeatFree']);
        self::assertSame([], $view['notices']);
        self::assertSame('Acme Sign', $view['portalName']);
        self::assertSame(WhmcsFake::TOKEN, $view['csrfToken']);
        self::assertSame('clientarea.php?action=productdetails&id=101&customAction=people', $view['pageUrl']);
        self::assertSame('clientarea.php?action=productdetails&id=101', $view['overviewUrl']);
        self::assertSame(['firstName' => '', 'lastName' => '', 'email' => '', 'list' => ''], $view['form']);
    }

    #[Test]
    public function itAddsAPersonWhileASeatIsFree(): void
    {
        $this->queueToken();
        $this->transport->queueData(['members' => [ApiFixtures::user()]]);
        $this->transport->queueData(ApiFixtures::addedPeople(['ada@acme.test' => 'created']));
        $this->transport->queueData(['members' => [ApiFixtures::user(), ApiFixtures::user(['id' => 'u-2'])]]);

        $view = $this->submit(self::ADA);

        self::assertSame([[
            'level' => 'success',
            'lines' => ['ada@acme.test was added, and is sent an email with a link to set a password.'],
        ]], $view['notices']);
        self::assertCount(2, $view['people']);
        self::assertStringContainsString('O\'Neil', (string) $this->transport->requests()[3]->body);
        self::assertSame(
            [...self::FIRST_CALLS, self::MEMBERS_CALL, R::ADD_PEOPLE_CALL, self::MEMBERS_CALL],
            $this->calls(),
        );
    }

    #[Test]
    public function itAddsNobodyOnceTheSeatsAreTaken(): void
    {
        $this->queueToken();
        $this->transport->queueData(['members' => array_fill(0, 20, ApiFixtures::user())]);

        $view = $this->submit(self::ADA);

        self::assertSame('danger', $view['notices'][0]['level'] ?? null);
        self::assertFalse($view['hasSeatFree']);
        self::assertSame('O\'Neil', $view['form']['lastName']);
        self::assertSame([...self::FIRST_CALLS, self::MEMBERS_CALL], $this->calls());
    }

    #[Test]
    public function itAddsPeoplePastTheSeatsWhereTheProductSaysSo(): void
    {
        $this->peopleSetting = ProductSettings::PEOPLE_ANY_NUMBER;
        $this->queueAccessToken();
        $this->transport->queueData(ApiFixtures::addedPeople(['ada@acme.test' => 'created']));
        $this->transport->queueData(R::dashboard());
        $this->transport->queueData(['members' => array_fill(0, 21, ApiFixtures::user())]);

        $view = $this->submit(self::ADA);

        self::assertSame('success', $view['notices'][0]['level'] ?? null);
        self::assertTrue($view['hasSeatFree']);
        self::assertFalse($view['keepsWithinSeats']);
    }

    #[Test]
    public function itShowsAListToConfirmWithoutAskingWhoIsOnThePortal(): void
    {
        $this->peopleSetting = ProductSettings::PEOPLE_ANY_NUMBER;

        $view = $this->submit(['do' => 'check_list', 'list' => 'Ada, Lovelace, ada@acme.test'] + self::ADA);

        self::assertSame([['name' => 'Ada Lovelace', 'email' => 'ada@acme.test']], $view['toConfirm']);
        self::assertSame([], $view['notices']);
        self::assertSame([], $this->transport->requests());
    }

    #[Test]
    public function itChangesNothingWithoutThisSessionsToken(): void
    {
        $this->queueToken();
        $this->transport->queueData(['members' => [ApiFixtures::user()]]);
        $refused = [[
            'level' => 'danger',
            'lines' => ['This page had been open too long, so nothing was changed. Try again.'],
        ]];

        self::assertSame($refused, $this->submit(['token' => 'another'] + self::ADA)['notices']);
        self::assertSame($refused, $this->submit(array_diff_key(self::ADA, ['token' => true]))['notices']);
        self::assertSame($refused, $this->submit(['token' => [WhmcsFake::TOKEN]] + self::ADA)['notices']);
        self::assertSame([...self::FIRST_CALLS, self::MEMBERS_CALL], $this->calls());
    }

    #[Test]
    public function itMakesAtMostTenChangesAMinute(): void
    {
        $this->queueToken();
        $this->transport->queueData(['members' => [ApiFixtures::user()]]);
        $remove = ['token' => WhmcsFake::TOKEN, 'do' => 'remove', 'user' => 'u-9'];
        for ($change = 1; $change <= 10; $change++) {
            $notice = $this->submit($remove)['notices'][0];
            self::assertSame('That person is not on the portal any more.', $notice['lines'][0]);
        }

        self::assertSame(
            'That is a lot of changes in a minute, so nothing was changed. Wait a little, then try again.',
            $this->submit($remove)['notices'][0]['lines'][0],
        );
        self::assertSame(
            'That is a lot of changes in a minute, so nothing was changed. Wait a little, then try again.',
            $this->submit($remove, serviceId: 102)['notices'][0]['lines'][0],
            'Another service does not give the client ten more.',
        );
    }

    #[Test]
    public function itExplainsWhatTheCustomerCanPutRightAndLogsTheRest(): void
    {
        $this->queueToken();
        $this->transport->queueData(['members' => [ApiFixtures::user()]]);
        $this->transport->queueError(429, 'TOO_FREQUENT', headers: ['retry-after' => '240']);
        $this->transport->queueError(403, 'INSUFFICIENT_SCOPE');
        $invite = ['token' => WhmcsFake::TOKEN, 'do' => 'invite', 'user' => 'u-1'];

        self::assertSame(
            ['They were sent that email recently. Give it time to arrive before you send another.'],
            $this->submit($invite)['notices'][0]['lines'],
        );
        self::assertSame([], WhmcsFake::$activity);

        self::assertSame(
            ['We could not finish that right now. Check what is shown below before you try again.'],
            $this->submit($invite)['notices'][0]['lines'],
        );
        self::assertCount(1, WhmcsFake::$activity);
        self::assertStringStartsWith(
            'Sign.net: a change the customer made to the portal of service #101 failed: The Sign.net API key lacks',
            WhmcsFake::activityMessages()[0],
        );
    }

    #[Test]
    public function itSaysWhenThePeopleCannotBeLoaded(): void
    {
        $this->queueToken();
        $this->transport->queueError(403, 'INSUFFICIENT_SCOPE');

        $page = $this->area()->page(new CustomerRequest('GET', self::PAGE, []));

        self::assertNotNull($page);
        $view = $page['templateVariables']['signnet'];
        self::assertNull($view['people']);
        self::assertSame(
            ['We could not load the people on your portal right now. Please try again later.'],
            $view['notices'][0]['lines'],
        );
        self::assertStringStartsWith(
            'Sign.net: the client area\'s People page could not show the portal of service #101: The Sign.net API key',
            WhmcsFake::activityMessages()[0],
        );
    }

    /**
     * @param array<mixed> $form
     *
     * @return array<string, mixed>
     */
    private function submit(array $form, int $serviceId = self::SERVICE_ID): array
    {
        $page = $this->area(serviceId: $serviceId)->page(new CustomerRequest('POST', self::PAGE, $form));
        self::assertNotNull($page);

        return $page['templateVariables']['signnet'];
    }

    private function area(bool $isLive = true, int $serviceId = self::SERVICE_ID): CustomerArea
    {
        return new CustomerArea(
            $this->params(['configoption5' => $this->peopleSetting]),
            new ServiceLink($serviceId, $this->serverId, R::TENANT_ID, R::HOST, 'Acme Sign'),
            PrivateLabel::fromArray(R::label()),
            $isLive,
        );
    }
}
