<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Customer;

use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Tests\Unit\Whmcs\Admin\AdminPageTestCase;
use SignNet\Whmcs\Usage\ExtraCharges;
use SignNet\Whmcs\Usage\PortalUse;
use SignNet\Whmcs\Usage\UsageReading;
use SignNet\Whmcs\Usage\UsageRepository;
use WHMCS\Database\Capsule;

/**
 * What customers and administrators read once the reseller has translated every text. Here, a translation is the
 * text's English between « and ».
 */
final class TranslatedPagesTest extends AdminPageTestCase
{
    private const SETTINGS = ['configoption4' => 'shown'];

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../modules/servers/signnet/signnet.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $_LANG = [];
        include __DIR__ . '/../../../../modules/servers/signnet/texts.php';
        WhmcsFake::$texts = array_map(static fn (string $text): string => '«' . $text . '»', $_LANG);
        $this->insertService(status: 'Active');
        $this->linkPortal();
        (new UsageRepository())->save(new PortalUse(
            R::TENANT_ID,
            new UsageReading(1_796_083_200_000, null, [], [], [ItemCode::DOCUMENTS => 120], [], time()),
            new ExtraCharges(),
        ));
        $this->queueToken();
    }

    #[Test]
    public function customersReadTheOverviewInTheirLanguage(): void
    {
        $this->transport->queueData(R::label([
            'status' => 'Active',
            'domainSetup' => ['verified' => true] + ApiFixtures::domainSetup(),
        ]));

        $view = signnet_ClientArea($this->params(self::SETTINGS))['templateVariables']['signnet'];

        self::assertSame('«Active»', $view['stateLabel']);
        self::assertSame('«Your package: Starter»', $view['packageTitle']);
        self::assertSame('«Documents»', $view['allocated'][0]['item'] ?? null);
        self::assertSame('««Documents»: 120 of 500 used»', $view['usage']['items'][0]['text']);
        self::assertSame('«Open portal»', $view['text']['overview_open']);
        self::assertSame(['Acme Sign', 'Starter'], self::notTranslated($view));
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
    public function administratorsReadEnglish(): void
    {
        Capsule::table('tblclients')->insert(['id' => self::CLIENT_ID, 'companyname' => 'Acme']);

        $portals = $this->get(['page' => 'portals']);

        self::assertStringContainsString('Documents: 120', $portals);
        self::assertStringNotContainsString('«', $portals);
    }

    /**
     * @param array<string, mixed> $view
     *
     * @return list<string> What has a capitalised word outside « and »: a name, or a text nobody can translate.
     */
    private static function notTranslated(array $view): array
    {
        $words = [];
        array_walk_recursive($view, static function (mixed $value) use (&$words): void {
            if (is_string($value) && preg_match('/^[^«]*\b\p{Lu}\p{Ll}/u', $value) === 1) {
                $words[] = $value;
            }
        });

        return array_values(array_unique($words));
    }
}
