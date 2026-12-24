<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Customer;

use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\Upload;
use SignNet\Tests\Support\WhmcsCatalogueSchema;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Tests\Unit\Whmcs\Admin\AdminPageTestCase;
use SignNet\Whmcs\Branding\BrandingForm;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Hooks\CartValidator;
use SignNet\Whmcs\Usage\ExtraCharges;
use SignNet\Whmcs\Usage\PortalUse;
use SignNet\Whmcs\Usage\UsageReading;
use SignNet\Whmcs\Usage\UsageRepository;
use WHMCS\Database\Capsule;
use WHMCS\User\Client;
use WHMCS\User\User;

/**
 * What customers and administrators read once the reseller has translated every text. Here, a translation is the
 * text's English between « and ».
 */
final class TranslatedPagesTest extends AdminPageTestCase
{
    private const SETTINGS = [
        'configoption4' => 'shown',
        'configoption5' => 'any_number',
        'configoption6' => 'shown',
    ];

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../modules/servers/signnet/signnet.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        WhmcsFake::$client = new Client(self::CLIENT_ID, 70);
        WhmcsFake::$user = new User(70);
        $_LANG = [];
        include __DIR__ . '/../../../../modules/servers/signnet/texts.php';
        WhmcsFake::$texts = array_map(static fn (string $text): string => '«' . $text . '»', $_LANG);
        $this->insertService(status: 'Active');
        $this->linkPortal();
        $this->readUsage(120);
        $this->queueToken();
    }

    protected function tearDown(): void
    {
        unset($_GET['customAction'], $_SERVER['REQUEST_METHOD']);
        $_POST = $_FILES = [];
        parent::tearDown();
    }

    #[Test]
    public function customersReadTheOverviewInTheirLanguage(): void
    {
        $this->transport->queueData($this->portal());

        $view = $this->customerSees('');

        self::assertGivesWhatItsTemplateNames('overview', $view);
        self::assertSame('«Active»', $view['stateLabel']);
        self::assertSame('«Your package: Starter»', $view['packageTitle']);
        self::assertSame('«Documents»', $view['allocated'][0]['item'] ?? null);
        self::assertSame('««Documents»: 120 of 500 used»', $view['usage']['items'][0]['text']);
        self::assertSame('«Open portal»', $view['text']['overview_open']);
        self::assertSame(['Acme Sign', 'Starter'], self::notTranslated($view));

        $this->readUsage(620, until: 1_798_761_600_000);
        $view = $this->customerSees('');

        self::assertSame('«120 over»', $view['usage']['items'][0]['past']);
        self::assertSame(
            '«Documents and notarisations are counted from 01/12/2026 and start again on 01/01/2027.»',
            $view['usage']['counted'],
        );
    }

    #[Test]
    public function customersReadThePeoplePageInTheirLanguage(): void
    {
        $this->transport->queueData($this->portal());
        $this->transport->queueData(ApiFixtures::addedPeople(['ada@acme.test' => 'created']));
        $this->transport->queueData(['members' => [ApiFixtures::user()]]);

        $view = $this->customerSees('people', [
            'do' => 'add',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => 'ada@acme.test',
        ]);

        self::assertGivesWhatItsTemplateNames('people', $view);
        self::assertSame(
            ['«ada@acme.test was added, and is sent an email with a link to set a password.»'],
            $view['notices'][0]['lines'],
        );
        self::assertSame('«People on Acme Sign»', $view['title']);
        self::assertSame('«Member»', $view['people'][0]['role']);
        self::assertSame(['Bo Chan'], self::notTranslated($view));
    }

    #[Test]
    public function customersReadTheColoursAndLogosPageInTheirLanguage(): void
    {
        $this->transport->queueData($this->portal());
        $this->transport->queueJson(200, ApiFixtures::branding());

        $view = $this->customerSees('branding', [
            'do' => 'colors',
            'colors' => ['colorPrimary' => 'blue'],
            'shown' => ['colorPrimary' => '#1976d2'],
        ]);

        self::assertGivesWhatItsTemplateNames('branding', $view);
        self::assertSame(
            ['««Primary» is not a colour in hex, such as #1976d2, so nothing was changed.»'],
            $view['notices'][0]['lines'],
        );
        self::assertSame('«Colours and logos of Acme Sign»', $view['title']);
        self::assertSame('«Buttons and key highlights»', $view['branding']['colors'][0]['hint']);
        self::assertSame([BrandingForm::COLOR_PATTERN], self::notTranslated($view));
    }

    #[Test]
    public function whatBecameOfAFormIsSaidInTheirLanguage(): void
    {
        $members = ['members' => [ApiFixtures::user()]];
        $added = ApiFixtures::addedPeople([
            'ada@acme.test' => 'created',
            'bo@acme.test' => 'created',
            'cy@acme.test' => 'INVALID_EMAIL',
        ]);
        $added['results'][0]['isAdmin'] = true;
        foreach ([$this->portal(), $members, [], $members, [], $added] as $answer) {
            $this->transport->queueData($answer);
        }
        $this->transport->queueError(403, 'INSUFFICIENT_SCOPE');
        $list = "Ada, Lovelace, ada@acme.test\n";

        $lines = array_merge(...array_map(
            static fn (array $view): array => array_merge(...array_column($view['notices'], 'lines')),
            [
                $this->customerSees('people', ['do' => 'remove', 'user' => 'u-1']),
                $this->customerSees('people', ['do' => 'invite', 'user' => 'u-1']),
                $this->customerSees('people', ['do' => 'add_list', 'list' => '']),
                $this->customerSees('people', ['do' => 'check_list', 'list' => $list . str_repeat("cy\n", 12)]),
                $this->customerSees('people', ['do' => 'add_list', 'list' => $list]),
            ],
        ));

        self::assertCount(19, $lines);
        self::assertSame(
            array_fill(0, 10, 'cy'),
            array_values((array) preg_grep('/^«.*»$/u', $lines, PREG_GREP_INVERT)),
            'Only what they typed is not a text.',
        );
    }

    #[Test]
    public function newColoursAndLogosAreSaidInTheirLanguage(): void
    {
        $this->transport->queueData($this->portal());
        foreach ([[], ApiFixtures::branding(), [], ApiFixtures::branding()] as $answer) {
            $this->transport->queueJson(200, $answer === [] ? ['status' => 'OK', 'data' => []] : $answer);
        }

        $colours = $this->customerSees('branding', ['do' => 'colors', 'colors' => ['colorPrimary' => '#123456']]);
        $_FILES = ['logo' => Upload::of('<svg></svg>'), 'sign_in_logo' => Upload::of('<svg></svg>')];
        $logos = $this->customerSees('branding', ['do' => 'logos']);

        self::assertStringStartsWith('«The colours were saved.', $colours['notices'][0]['lines'][0]);
        self::assertStringStartsWith('«The logos were saved.', $logos['notices'][0]['lines'][0]);
    }

    #[Test]
    public function whatWentWrongIsSaidInTheirLanguageAndLoggedInEnglish(): void
    {
        $this->transport->queueData($this->portal());
        $this->transport->queueData(['members' => [ApiFixtures::user()]]);
        $this->transport->queueError(429, 'TOO_FREQUENT', headers: ['retry-after' => '240']);
        $this->transport->queueError(403, 'INSUFFICIENT_SCOPE');
        $this->transport->queueError(403, 'INSUFFICIENT_SCOPE');
        $invite = ['do' => 'invite', 'user' => 'u-1'];

        $notices = array_map(static fn (array $view): string => $view['notices'][0]['lines'][0], [
            $this->customerSees('people', $invite),
            $this->customerSees('people', $invite),
            $this->customerSees('people', ['token' => 'another']),
            $this->customerSees('branding'),
        ]);

        self::assertSame([
            '«They were sent that email recently. Give it time to arrive before you send another.»',
            '«We could not finish that right now. Check what is shown below before you try again.»',
            '«This page had been open too long, so nothing was changed. Try again.»',
            '«We could not load your portal\'s colours and logos right now. Please try again later.»',
        ], $notices);
        self::assertCount(2, WhmcsFake::$activity);
        self::assertStringNotContainsString('«', implode("\n", WhmcsFake::activityMessages()));
    }

    #[Test]
    public function checkAgainAnswersInTheirLanguageAsHtml(): void
    {
        WhmcsFake::$texts['signnet_dns_check_failed'] = 'Impossible de vérifier <b>l\'adresse</b>.';
        $this->transport->queueError(403, 'INSUFFICIENT_SCOPE');

        self::assertSame(
            'Impossible de vérifier &lt;b&gt;l\'adresse&lt;/b&gt;.',
            signnet_checkDomain($this->params()),
        );
        self::assertSame('«You can check again in a minute.»', signnet_checkDomain($this->params()));
    }

    #[Test]
    public function checkoutRefusesAnOrderInTheirLanguageAsHtml(): void
    {
        $productId = WhmcsCatalogueSchema::insertProduct('Starter', 'signnet');
        $fieldId = WhmcsCatalogueSchema::insertCustomField($productId, 'Portal address');
        $order = static fn (string $address): array => ['pid' => $productId, 'customfields' => [$fieldId => $address]];
        WhmcsFake::$texts['signnet_checkout_address_taken'] = 'L\'adresse :address est <b>prise</b>.';

        self::assertSame(
            [
                'L&#039;adresse sign.acme.test est &lt;b&gt;prise&lt;/b&gt;.',
                'Starter: «&#039;acme&#039; is not a valid portal address. Use a hostname such as sign.example.com: '
                    . 'letters, digits and hyphens, with at least one dot.»',
            ],
            (new CartValidator())->validate([$order('sign.acme.test'), $order('acme')], []),
        );
    }

    #[Test]
    public function checkoutGivesEveryReasonInTheirLanguage(): void
    {
        self::learnSignNetsOwnDomain();
        $productId = WhmcsCatalogueSchema::insertProduct('starter', 'signnet');
        $order = static fn (string $address): array => ['pid' => $productId, 'domain' => $address];

        $errors = (new CartValidator())->validate(
            [$order(''), $order('new.acme.test'), $order('new.acme.test'), $order('acme.sign.test')],
            ['custtype' => 'new'],
        );

        self::assertCount(4, $errors);
        self::assertSame([], self::notTranslated($errors));
    }

    #[Test]
    public function whatCreateAnswersIsInEnglish(): void
    {
        $this->insertService(102);

        $answer = signnet_CreateAccount($this->params([
            'serviceid' => 102,
            'customfields' => ['Portal address' => 'acme'],
        ]));

        self::assertStringStartsWith('\'acme\' is not a valid portal address.', $answer);
        self::assertSame($answer, (new ServiceRepository())->find(102)?->lastError);
    }

    #[Test]
    public function administratorsReadEnglish(): void
    {
        Capsule::table('tblclients')->insert(['id' => self::CLIENT_ID, 'companyname' => 'Acme']);
        $this->transport->queueData(['members' => [ApiFixtures::user()]]);
        $this->transport->queueJson(200, ApiFixtures::branding());
        $portal = ['page' => 'portals', 'service' => (string) self::SERVICE_ID];

        $portals = $this->get(['page' => 'portals']);
        $people = $this->post(['action' => 'people'] + $portal, ['do' => 'remove', 'user' => 'u-9']);
        $branding = $this->post(['action' => 'branding'] + $portal, ['do' => 'logos']);

        self::assertStringContainsString('Documents: 120', $portals);
        self::assertStringContainsString('That person is not on the portal any more.', $people);
        self::assertStringContainsString('<td>Member</td>', $people);
        self::assertStringContainsString('Choose a logo to upload.', $branding);
        self::assertStringContainsString('Buttons and key highlights', $branding);
        self::assertStringNotContainsString('«', $portals . $people . $branding);
    }

    private function readUsage(int $documents, ?int $until = null): void
    {
        (new UsageRepository())->save(new PortalUse(
            R::TENANT_ID,
            new UsageReading(1_796_083_200_000, $until, [], [], [ItemCode::DOCUMENTS => $documents], [], time()),
            new ExtraCharges(),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function portal(): array
    {
        return R::label([
            'status' => 'Active',
            'domainSetup' => ['verified' => true] + ApiFixtures::domainSetup(),
        ]);
    }

    /**
     * @param array<string, mixed> $form Submitted with the session's token unless it names another.
     *
     * @return array<string, mixed> What the template is given.
     */
    private function customerSees(string $page, array $form = []): array
    {
        $_GET['customAction'] = $page;
        $_SERVER['REQUEST_METHOD'] = $form === [] ? 'GET' : 'POST';
        $_POST = $form + ['token' => WhmcsFake::TOKEN];

        return signnet_ClientArea($this->params(self::SETTINGS))['templateVariables']['signnet'];
    }

    /**
     * Smarty shows nothing where a template names what it is not given.
     *
     * @param array<string, mixed> $view
     */
    private static function assertGivesWhatItsTemplateNames(string $template, array $view): void
    {
        $file = __DIR__ . '/../../../../modules/servers/signnet/templates/' . $template . '.tpl';
        preg_match_all('/\$signnet\.(\w+)/', (string) file_get_contents($file), $names);

        self::assertSame([], array_values(array_diff($names[1], array_keys($view))), $template);
    }

    /**
     * @param array<mixed> $view
     *
     * @return list<string> What has a capitalised word outside « and »: a name, or a text nobody can translate.
     */
    private static function notTranslated(array $view): array
    {
        $words = [];
        array_walk_recursive($view, static function (mixed $value) use (&$words): void {
            $rest = is_string($value) ? preg_replace('/«(?:[^«»]++|(?R))*+»/u', '', $value) : '';
            if (preg_match('/\b\p{Lu}\p{Ll}/u', (string) $rest) === 1) {
                $words[] = $value;
            }
        });

        return array_values(array_unique($words));
    }
}
