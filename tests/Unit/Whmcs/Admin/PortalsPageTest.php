<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Exception\TransportException;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\Upload;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Tests\Support\WhmcsSchema;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\Admin\AdminRouter;
use SignNet\Whmcs\Db\Cache;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Usage\ExtraCharges;
use SignNet\Whmcs\Usage\PortalUse;
use SignNet\Whmcs\Usage\UsageReading;
use SignNet\Whmcs\Usage\UsageRepository;
use WHMCS\Database\Capsule;

/**
 * The addon's Portals tab, with service 101's portal on the server the test's Sign.net answers for.
 */
final class PortalsPageTest extends AdminPageTestCase
{
    private const PEOPLE = ['page' => 'portals', 'action' => 'people', 'service' => '101'];
    private const BRANDING = ['page' => 'portals', 'action' => 'branding', 'service' => '101'];
    private const SUPPORT = ['page' => 'portals', 'action' => 'support'];
    private const PEOPLE_URL = 'addonmodules.php?module=signnet_reseller&amp;page=portals&amp;action=people&amp;'
        . 'service=101';

    protected function setUp(): void
    {
        parent::setUp();
        Capsule::table('tblclients')->insert(['id' => self::CLIENT_ID, 'companyname' => 'Acme &amp; Co']);
        $this->insertService(status: 'Active');
        $this->linkPortal();
    }

    #[Test]
    public function itListsEveryLivePortalWithoutAskingSignNet(): void
    {
        $this->insertService(102);
        (new ServiceRepository())->save(new ServiceLink(102, $this->serverId, 'b'));
        $this->insertService(103);
        (new ServiceRepository())->save(new ServiceLink(103, $this->serverId));
        $this->insertService(104);
        (new ServiceRepository())->save(
            new ServiceLink(104, $this->serverId, 'd', 'gone.test', state: ServiceLink::STATE_TERMINATED),
        );
        $this->keepUse([ItemCode::DOCUMENTS => 90, ItemCode::SEATS => 7, ItemCode::NOTARIZATIONS => 3]);

        $html = $this->get(['page' => 'portals']);

        self::assertStringContainsString(
            'sign.acme.test<br><small>Acme Sign</small></td><td>Acme &amp; Co</td>'
                . '<td><a href="clientsservices.php?userid=7&amp;id=101">#101</a> Active</td>'
                . '<td>Documents: 90 of 100 <span class="label label-warning">Running low</span><br>'
                . 'Seats: 7 of 5 <span class="label label-danger">2 past the package</span><br>'
                . 'Templates: 0<br>Notarisations: 3</td>',
            $html,
        );
        self::assertStringContainsString('id=102">#102</a> Pending</td><td>Not read yet</td>', $html);
        self::assertStringContainsString('action=import" class="btn btn-default">Import existing portals</a>', $html);
        self::assertStringContainsString('<a href="' . self::PEOPLE_URL . '" class="btn btn-default btn-sm">', $html);
        self::assertStringNotContainsString('#103', $html);
        self::assertStringNotContainsString('#104', $html);
        self::assertSame([], $this->calls());
    }

    #[Test]
    public function itDatesFiguresTheCronHasNotReadForHours(): void
    {
        $this->keepUse([ItemCode::DOCUMENTS => 90]);
        self::assertStringNotContainsString('Last read', $this->get(['page' => 'portals']));

        $readAt = time() - 4 * 3_600;
        $this->keepUse([ItemCode::DOCUMENTS => 90], $readAt);

        self::assertStringContainsString(
            '<br><small>Last read ' . gmdate('Y-m-d H:i', $readAt) . ' UTC</small></td>',
            $this->get(['page' => 'portals']),
        );
    }

    #[Test]
    public function aNewerServiceWithTheIdOfADeletedOneManagesNoneOfItsPortal(): void
    {
        Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->update(['orderid' => 600, 'userid' => 8]);

        self::assertStringNotContainsString('sign.acme.test', $this->get(['page' => 'portals']));
        self::assertStringContainsString(
            'Service #101 manages no live portal.',
            $this->post(self::PEOPLE, ['do' => 'remove', 'user' => 'u-1']),
        );
        self::assertSame([], $this->calls());
    }

    #[Test]
    public function itSaysWhenAServiceManagesNoPortal(): void
    {
        $html = $this->get(['service' => '999'] + self::PEOPLE);

        self::assertStringContainsString('Service #999 manages no live portal.', $html);
        self::assertStringContainsString('sign.acme.test', $html);
    }

    #[Test]
    public function itShowsThePeopleOnAPortal(): void
    {
        $this->keepUse([ItemCode::SEATS => 2]);
        $this->queueToken();
        $this->transport->queueData(['members' => [
            ApiFixtures::user(['id' => 'u-0', 'role' => 'owner', 'email' => 'ada@acme.test']),
            ApiFixtures::user(['firstName' => '<b>Bo</b>', 'email' => 'bo.o\'neil@acme.test']),
        ]]);

        $html = $this->get(self::PEOPLE);

        self::assertStringContainsString('People on this portal: 2. Seats in its package: 5.', $html);
        self::assertStringContainsString('<td>&lt;b&gt;Bo&lt;/b&gt; Chan</td><td>bo.o&#039;neil@acme.test</td>', $html);
        self::assertSame(1, substr_count($html, 'value="remove"'), 'The owner cannot be removed.');
        self::assertStringContainsString(
            'data-confirm="Remove bo.o&#039;neil@acme.test from this portal? They can no longer sign in. What they '
                . 'signed and sent stays." onsubmit="return confirm(this.dataset.confirm)"',
            $html,
        );
        self::assertStringContainsString('aria-label="Remove bo.o&#039;neil@acme.test">Remove</button>', $html);
        self::assertStringContainsString('aria-label="Email a set-password link to ada@acme.test">', $html);
        self::assertSame(2, substr_count($html, 'value="invite"'));
        self::assertStringContainsString('Acme &amp; Co', $html);
    }

    #[Test]
    public function itSaysWhenNobodyCanSignIn(): void
    {
        Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->update(['domainstatus' => 'Suspended']);
        $this->queueToken();
        $this->transport->queueData(['members' => [ApiFixtures::user()]]);

        self::assertStringContainsString(
            'The service is suspended, so nobody can sign in to the portal until you unsuspend it.',
            $this->get(self::PEOPLE),
        );
    }

    #[Test]
    public function itSaysWhenAPersonsEmailWouldLeadNowhere(): void
    {
        $this->queueToken();
        $this->transport->queueData(['members' => [ApiFixtures::user()]]);
        $warning = 'Until it does, the link in the email a new person gets does not open.';

        self::assertStringContainsString($warning, $this->get(self::PEOPLE));

        $links = new ServiceRepository();
        $link = $links->find(self::SERVICE_ID);
        self::assertNotNull($link);
        $links->save($link->with(['domainSetup' => ['verified' => true] + ApiFixtures::domainSetup()]));
        self::assertStringNotContainsString($warning, $this->get(self::PEOPLE));
    }

    #[Test]
    public function itAddsAnAdministrator(): void
    {
        $this->queueAccessToken();
        $this->transport->queueData(ApiFixtures::addedPeople(['ada@acme.test' => 'created']));
        $this->transport->queueData(R::dashboard());
        $this->transport->queueData(['members' => [ApiFixtures::user()]]);

        $html = $this->post(self::PEOPLE, [
            'do' => 'add',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => 'ada@acme.test',
            'is_admin' => '1',
        ]);

        self::assertStringContainsString(
            '<div class="alert alert-success">ada@acme.test was added, and is sent an email with a link to set a '
                . 'password.</div>',
            $html,
        );
        $people = $this->bodySentTo(R::ADD_PEOPLE_CALL)['people'];
        self::assertIsArray($people);
        self::assertTrue($people[0]['isAdmin']);
        self::assertStringNotContainsString('value="Ada"', $html, 'The form is empty for the next person.');
        self::assertSame(90, $this->transport->requests()[1]->timeoutSeconds, 'A long list is given long.');
    }

    #[Test]
    public function itKeepsWhatWasTypedWhenSignNetRefuses(): void
    {
        $this->queueAccessToken();
        $this->transport->queueError(400, 'SEAT_QUOTA_REACHED');
        $this->transport->queueData(R::dashboard());
        $this->transport->queueData(['members' => []]);

        $html = $this->post(self::PEOPLE, [
            'do' => 'add',
            'first_name' => 'Ada',
            'last_name' => 'O&#039;Neil',
            'email' => 'ada@acme.test',
        ]);

        self::assertStringContainsString('<div class="alert alert-danger">', $html);
        self::assertStringContainsString('value="O&#039;Neil"', $html);
    }

    #[Test]
    public function itShowsAPastedListBeforeItIsAdded(): void
    {
        $html = $this->post(self::PEOPLE, [
            'do' => 'check_list',
            'list' => "Ada, Lovelace, ada@acme.test\r\nBo, Chan, bo@acme.test",
        ]);

        self::assertStringContainsString('Add these 2 people?', $html);
        self::assertStringContainsString(
            'value="ada@acme.test, Ada, Lovelace' . "\n" . 'bo@acme.test, Bo, Chan"',
            $html,
        );
        self::assertSame([], $this->calls());
    }

    #[Test]
    public function itManagesAPortalOnItsServicesOwnServer(): void
    {
        $other = WhmcsSchema::insertServer(self::API_KEY, 'api.other.test');
        Capsule::table('tblhosting')->where('id', self::SERVICE_ID)->update(['server' => $other]);
        $this->queueToken();
        $this->transport->queueData(['members' => []]);

        $this->get(self::PEOPLE);

        self::assertSame(
            'https://api.other.test' . R::LABEL . '/members',
            $this->transport->lastRequest()->url,
        );
    }

    #[Test]
    public function itChangesHowAPortalLooks(): void
    {
        $this->queueAccessToken();
        $this->transport->queueData([]);
        $this->transport->queueJson(200, ApiFixtures::branding(['primary' => '#abc']));

        $html = $this->post(self::BRANDING, [
            'do' => 'colors',
            'colors' => ['colorPrimary' => '#abc'],
            'shown' => ['colorPrimary' => '#1976d2'],
        ]);

        self::assertStringContainsString('The colours were saved.', $html);
        self::assertStringContainsString('name="colors[colorPrimary]" value="#abc"', $html);
        self::assertStringContainsString(
            '<input type="color" aria-label="Pick the colour: Primary" value="#aabbcc" oninput',
            $html,
        );
        self::assertStringContainsString(' pattern="#([0-9A-Fa-f]{3}){1,2}" title="A colour in hex', $html);
        self::assertMatchesRegularExpression(
            '/<label for="(signnet-[0-9a-f]{8})">Footer<\/label><div[^>]*><input id="\1" type="text"/',
            $html,
            'The label is the text field\'s.',
        );
        self::assertStringContainsString(
            ' alt="" referrerpolicy="no-referrer" style="max-width:270px;max-height:180px;padding:8px;'
                . 'background:#1976d2">',
            $html,
            'The header logo, on the top bar\'s colour.',
        );
        self::assertStringContainsString(
            ' alt="" referrerpolicy="no-referrer" style="max-width:270px;max-height:180px">',
            $html,
            'The sign-in page\'s logo.',
        );
        self::assertSame(30, $this->transport->requests()[1]->timeoutSeconds, 'A change is given long.');
        self::assertSame(
            ['Sign.net: the colours of the portal sign.acme.test (service #101) were changed.'],
            WhmcsFake::activityMessages(),
        );
    }

    #[Test]
    public function itUploadsALogo(): void
    {
        WhmcsSchema::setAddonSettings(['logo_upload_url' => 'https://files.sign.test']);
        $this->queueAccessToken();
        $this->transport->queueData([]);
        $this->transport->queueJson(200, ApiFixtures::branding());
        Cache::put($this->portalCacheKey(), R::label(), 60);

        $html = $this->post(
            self::BRANDING,
            ['do' => 'logos'],
            ['logo' => Upload::of('<svg></svg>')],
        );

        self::assertStringContainsString('The logo was saved.', $html);
        self::assertNull(Cache::get($this->portalCacheKey()), 'The service page says which logos were uploaded.');
        $upload = $this->transport->requests()[1];
        self::assertSame('https://files.sign.test/console/tenant/upload-logos', $upload->url);
        self::assertStringContainsString('<svg></svg>', (string) $upload->body);
        self::assertStringContainsString(' enctype="multipart/form-data"', $html);
    }

    #[Test]
    public function theAddonHandsOnTheFilesOfAForm(): void
    {
        require_once __DIR__ . '/../../../../modules/addons/signnet_reseller/signnet_reseller.php';
        $this->queueAccessToken();
        $this->transport->queueJson(200, ApiFixtures::branding());
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_GET = self::BRANDING;
        $_POST = ['token' => WhmcsFake::TOKEN, 'do' => 'logos'];
        $_FILES = ['logo' => Upload::of('hello')];

        ob_start();
        signnet_reseller_output(['modulelink' => self::MODULE_LINK]);
        $html = (string) ob_get_clean();
        unset($_SERVER['REQUEST_METHOD']);
        $_GET = $_POST = $_FILES = [];

        self::assertStringContainsString('A logo must be a PNG, JPEG, GIF or SVG image', $html);
    }

    #[Test]
    public function itSaysWhenPhpDroppedAFormThatWasTooLarge(): void
    {
        $html = (new AdminRouter())->render(['modulelink' => self::MODULE_LINK], self::BRANDING, [], 'POST');

        self::assertStringContainsString('That was too large for this server to receive', $html);
        self::assertSame([], $this->calls());
    }

    #[Test]
    public function itSaysWhereNewOwnersAskForHelp(): void
    {
        $this->queueAccessToken();
        $this->transport->queueData(
            ['supportEmail' => 'help@reseller.test', 'supportUrl' => null] + R::dashboard(),
        );

        $html = $this->get(self::SUPPORT);

        self::assertStringContainsString('name="email" value="help@reseller.test"', $html);
    }

    #[Test]
    public function itChangesWhereNewOwnersAskForHelp(): void
    {
        $this->queueToken();
        $this->transport->queueData(['supportEmail' => null, 'supportUrl' => 'https://help.reseller.test']);

        $html = $this->post(self::SUPPORT, ['email' => '', 'url' => 'https://help.reseller.test']);

        self::assertStringContainsString('Saved. New owners are told of it from now on.', $html);
        self::assertSame(
            ['supportEmail' => '', 'supportUrl' => 'https://help.reseller.test'],
            $this->bodySentTo('POST ' . R::API . '/support-contact'),
        );
        self::assertSame(
            ['Sign.net: where new portal owners ask for help was changed.'],
            WhmcsFake::activityMessages(),
        );
    }

    #[Test]
    public function newOwnersCanBeGivenNoContact(): void
    {
        $this->queueToken();
        $this->transport->queueData(['supportEmail' => null, 'supportUrl' => null]);

        $html = $this->post(self::SUPPORT, ['email' => '', 'url' => '']);

        self::assertStringContainsString('Saved. New owners are given no contact from now on.', $html);
    }

    #[Test]
    public function aSupportPageMustBeHttps(): void
    {
        $html = $this->post(self::SUPPORT, ['email' => '', 'url' => 'http://help.reseller.test']);

        self::assertStringContainsString('The web page must start with https://, so nothing was saved.', $html);
        self::assertStringContainsString('value="http://help.reseller.test"', $html);
        self::assertSame([], $this->calls());
    }

    #[Test]
    public function itKeepsASupportContactSignNetRefuses(): void
    {
        $this->queueToken();
        $this->transport->queueError(400, 'INVALID_URL');

        $html = $this->post(self::SUPPORT, ['email' => '', 'url' => 'https://a:b@help.reseller.test']);

        self::assertStringContainsString('<div class="alert alert-danger">Sign.net refused the web page. ', $html);
        self::assertStringContainsString('value="https://a:b@help.reseller.test"', $html);
    }

    /**
     * @param array<string, string> $page
     * @param array<string, string> $form Empty to only look at the page.
     */
    #[Test]
    #[DataProvider('visits')]
    public function onlyAChangeIsGivenLong(array $page, array $form, int $seconds): void
    {
        $this->queueAccessToken();
        $timedOut = new TransportException('Operation timed out', true, timedOut: true);
        $this->transport->queue($timedOut, $timedOut, $timedOut, $timedOut);

        $form === [] ? $this->get($page) : $this->post($page, $form);

        self::assertSame($seconds, $this->transport->lastRequest()->timeoutSeconds);
    }

    /**
     * @return iterable<string, array{array<string, string>, array<string, string>, int}>
     */
    public static function visits(): iterable
    {
        yield 'the people on a portal' => [self::PEOPLE, [], 10];
        yield 'how a portal looks' => [self::BRANDING, [], 10];
        yield 'where new owners ask for help' => [self::SUPPORT, [], 10];
        yield 'the people on a portal before one is removed' => [
            self::PEOPLE,
            ['do' => 'remove', 'user' => 'u-1'],
            10,
        ];
        yield 'how a portal looks after new colours' => [self::BRANDING, ['do' => 'colors'], 10];
        yield 'a new contact' => [self::SUPPORT, ['email' => '', 'url' => ''], 30];
    }

    /**
     * @param array<string, int> $used Of a package of 100 documents and 5 seats.
     */
    private function keepUse(array $used, ?int $readAt = null): void
    {
        $package = [ItemCode::DOCUMENTS => 100, ItemCode::SEATS => 5];
        (new UsageRepository())->save(new PortalUse(
            R::TENANT_ID,
            new UsageReading(1_000, 2_000, $package, $package, $used, [], $readAt ?? time()),
            new ExtraCharges(),
        ));
    }
}
