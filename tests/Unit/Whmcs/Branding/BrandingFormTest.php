<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Branding;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\Exception\ValidationException;
use SignNet\Tests\Support\ModuleTestCase;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Support\Upload;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Whmcs\Branding\BrandingForm;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Support\Notice;

final class BrandingFormTest extends ModuleTestCase
{
    /** What the page showed: the colours of ApiFixtures::branding(). */
    private const SHOWN = [
        'colorPrimary' => '#1976d2',
        'colorPrimaryForeground' => '#ffffff',
        'colorAccent' => '#f5f5f5',
        'colorAccentForeground' => '#1a1a2e',
        'colorAppBarBackground' => '#1976d2',
        'colorFooterBackground' => '',
    ];

    #[Test]
    public function everyColourHasItsOwnNameAndHint(): void
    {
        self::assertSame([
            'colorPrimary' => ['Primary', 'Buttons and key highlights'],
            'colorPrimaryForeground' => ['Text on primary', 'Text on primary buttons'],
            'colorAccent' => ['Accent', 'Hover background of secondary buttons'],
            'colorAccentForeground' => ['Text on accent', 'Text on the accent background'],
            'colorAppBarBackground' => ['Top bar', 'Background of the top navigation bar'],
            'colorFooterBackground' => [
                'Footer',
                'Background of the footer. Leave it empty for your portal\'s own design.',
            ],
        ], BrandingForm::colors());
    }

    #[Test]
    public function itSendsOnlyTheColoursThatWereChanged(): void
    {
        $this->queueAccessToken();
        $this->transport->queueData([]);

        $notice = $this->changeColors(['colorPrimary' => '#ABC', 'colorFooterBackground' => '#222222']);

        self::assertEquals(
            Notice::done('The colours were saved. The portal may take up to 5 minutes to show them.'),
            $notice,
        );
        self::assertSame(
            ['domain' => R::HOST, 'colorPrimary' => '#abc', 'colorFooterBackground' => '#222222'],
            json_decode((string) $this->transport->lastRequest()->body, true),
        );
        self::assertSame(
            ['Sign.net: the colours of the portal sign.acme.test (service #101) were changed.'],
            WhmcsFake::activityMessages(),
        );
    }

    #[Test]
    public function anEmptiedFooterGoesBackToThePortalsOwnDesign(): void
    {
        $this->queueAccessToken();
        $this->transport->queueData([]);

        $this->form()->submit([
            'do' => 'colors',
            'colors' => ['colorFooterBackground' => ' '] + self::SHOWN,
            'shown' => ['colorFooterBackground' => '#222222'] + self::SHOWN,
        ], []);

        self::assertSame(
            ['domain' => R::HOST, 'colorFooterBackground' => null],
            json_decode((string) $this->transport->lastRequest()->body, true),
        );
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function refusals(): iterable
    {
        yield 'no hex' => [
            ['colorAppBarBackground' => 'red'],
            'Top bar is not a colour in hex, such as #1976d2, so nothing was changed.',
        ];
        yield 'nothing, for a colour every portal has' => [
            ['colorPrimary' => ''],
            'Primary is not a colour in hex, such as #1976d2, so nothing was changed.',
        ];
        yield 'the same colours' => [['colorPrimary' => '#1976D2'], 'Nothing was changed.'];
    }

    /**
     * @param array<string, string> $colors
     */
    #[Test]
    #[DataProvider('refusals')]
    public function itSendsNothingItKnowsToBeWrong(array $colors, string $message): void
    {
        self::assertEquals(Notice::notDone($message), $this->changeColors($colors));
        self::assertSame([], $this->transport->requests());
    }

    #[Test]
    public function itUploadsTheLogosThatWereChosen(): void
    {
        $this->queueToken();
        $this->transport->queueData([]);
        $this->transport->queueData([]);

        $notice = $this->form()->submit(['do' => 'logos'], [
            'logo' => Upload::of('<svg></svg>'),
            'sign_in_logo' => ['error' => UPLOAD_ERR_NO_FILE],
        ]);

        self::assertEquals(
            Notice::done('The logo was saved. A browser that showed the old one lately may go on showing it for a '
                . 'few hours.'),
            $notice,
        );
        self::assertSame([...self::FIRST_CALLS, 'POST /console/tenant/upload-logos'], $this->calls());
        $body = (string) $this->transport->lastRequest()->body;
        self::assertStringContainsString('name="logo"', $body);
        self::assertStringNotContainsString('name="bannerLogo"', $body);
        self::assertSame(
            ['Sign.net: the logos of the portal sign.acme.test (service #101) were changed.'],
            WhmcsFake::activityMessages(),
        );

        $both = ['logo' => Upload::of('<svg></svg>'), 'sign_in_logo' => Upload::of('<svg></svg>')];
        self::assertEquals(
            Notice::done('The logos were saved. A browser that showed the old ones lately may go on showing them '
                . 'for a few hours.'),
            $this->form()->submit(['do' => 'logos'], $both),
        );
    }

    #[Test]
    public function itWantsALogoToUpload(): void
    {
        self::assertEquals(
            Notice::notDone('Choose a logo to upload.'),
            $this->form()->submit(['do' => 'logos'], ['logo' => ['error' => UPLOAD_ERR_NO_FILE]]),
        );
        self::assertEquals(
            Notice::notDone('A logo must be a PNG, JPEG, GIF or SVG image, so nothing was changed.'),
            $this->form()->submit(['do' => 'logos'], ['sign_in_logo' => Upload::of('hello')]),
        );
        self::assertSame([], $this->transport->requests());
    }

    #[Test]
    public function itLeavesARefusalFromSignNetToThePage(): void
    {
        $this->queueAccessToken();
        $this->transport->queueError(400, 'INVALID_COLOR');

        $this->expectException(ValidationException::class);

        $this->changeColors(['colorPrimary' => '#abcdef']);
    }

    /**
     * @param array<string, string> $colors
     */
    private function changeColors(array $colors): ?Notice
    {
        return $this->form()->submit(
            ['do' => 'colors', 'colors' => $colors + self::SHOWN, 'shown' => self::SHOWN],
            [],
        );
    }

    private function form(): BrandingForm
    {
        return new BrandingForm(
            ClientFactory::fromParams($this->params()),
            new ServiceLink(self::SERVICE_ID, $this->serverId, R::TENANT_ID, R::HOST, 'Acme Sign'),
            self::CLIENT_ID,
        );
    }
}
