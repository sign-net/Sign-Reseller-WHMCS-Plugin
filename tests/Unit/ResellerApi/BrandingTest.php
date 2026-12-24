<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\ResellerApi;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\ResellerApi\ClientConfig;
use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\ServerException;
use SignNet\ResellerApi\Exception\UploadRefusedException;
use SignNet\ResellerApi\Exception\ValidationException;
use SignNet\ResellerApi\Http\Request;
use SignNet\ResellerApi\Http\Response;
use SignNet\ResellerApi\Model\LogoImage;
use SignNet\ResellerApi\Model\PortalColor;
use SignNet\ResellerApi\Model\SupportContact;
use SignNet\ResellerApi\ResellerClient;

final class BrandingTest extends ClientTestCase
{
    private const HOST = 'sign.acme.test';
    private const PNG = "\x89PNG\r\n\x1A\nrest of the image";

    protected function setUp(): void
    {
        parent::setUp();
        $this->storeUsableToken();
    }

    #[Test]
    public function itReadsHowAPortalLooks(): void
    {
        $this->transport->queueJson(200, ApiFixtures::branding());

        $branding = $this->client->getBranding(self::HOST);

        self::assertSame('GET /tenant/sign.acme.test/config.json', self::called($this->transport->lastRequest()));
        self::assertSame('Acme Sign', $branding->appName);
        self::assertSame('https://static.example.test/sign.acme.test/logo.png', $branding->logoUrl);
        self::assertSame('https://static.example.test/sign.acme.test/bannerLogo.png', $branding->signInLogoUrl);
        self::assertSame([
            PortalColor::PRIMARY => '#1976d2',
            PortalColor::PRIMARY_TEXT => '#ffffff',
            PortalColor::ACCENT => '#f5f5f5',
            PortalColor::ACCENT_TEXT => '#1a1a2e',
            PortalColor::TOP_BAR => '#1976d2',
            PortalColor::FOOTER => null,
        ], $branding->colors);
    }

    #[Test]
    public function itChangesOnlyTheColoursItIsGiven(): void
    {
        $this->transport->queueData(['domain' => self::HOST, 'message' => 'Colors updated successfully.']);

        $this->client->updateColors(self::HOST, [PortalColor::PRIMARY => '#004488', PortalColor::FOOTER => null]);

        $request = $this->transport->lastRequest();
        self::assertSame('POST /console/tenant/update-colors', self::called($request));
        self::assertSame(
            '{"domain":"sign.acme.test","colorPrimary":"#004488","colorFooterBackground":null}',
            $request->body,
        );
    }

    #[Test]
    public function itSendsNoColourOfAnUnknownName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->client->updateColors(self::HOST, ['colour' => '#004488']);
    }

    #[Test]
    public function itUploadsLogosAsAForm(): void
    {
        $this->transport->queueData(['message' => 'Logos updated successfully.']);

        $this->client->uploadLogos(self::HOST, LogoImage::of(self::PNG), LogoImage::of('<svg xmlns="x"></svg>'));

        $request = $this->transport->lastRequest();
        self::assertSame('POST /console/tenant/upload-logos', self::called($request));
        $type = (string) $request->header('Content-Type');
        self::assertMatchesRegularExpression('#^multipart/form-data; boundary=signnet-[0-9a-f]{32}$#D', $type);
        $boundary = substr($type, strlen('multipart/form-data; boundary='));
        self::assertSame(implode("\r\n", [
            '--' . $boundary,
            'Content-Disposition: form-data; name="data"',
            '',
            '{"domain":"sign.acme.test"}',
            '--' . $boundary,
            'Content-Disposition: form-data; name="logo"; filename="logo"',
            'Content-Type: image/png',
            '',
            self::PNG,
            '--' . $boundary,
            'Content-Disposition: form-data; name="bannerLogo"; filename="bannerLogo"',
            'Content-Type: image/svg+xml',
            '',
            '<svg xmlns="x"></svg>',
            '--' . $boundary . '--',
            '',
        ]), $request->body);
    }

    #[Test]
    public function itUploadsWhereSignNetSaysFilesGo(): void
    {
        $this->storeUsableToken(slug: null);
        $this->transport->queueData(['uploadBaseUrl' => 'https://files.sign.test'] + ApiFixtures::dashboard());
        $this->transport->queueData(['message' => 'Logos updated successfully.']);
        $this->transport->queueData(['message' => 'Logos updated successfully.']);

        $this->client->uploadLogos(self::HOST, null, LogoImage::of(self::PNG));
        $this->client->uploadLogos(self::HOST, null, LogoImage::of(self::PNG));

        self::assertSame([
            $this->config->baseUrl . '/console/dashboard',
            'https://files.sign.test/console/tenant/upload-logos',
            'https://files.sign.test/console/tenant/upload-logos',
        ], array_map(static fn (Request $request): string => $request->url, $this->transport->requests()));
    }

    #[Test]
    public function aLogoIsNotSentWhenSignNetCannotSayWhere(): void
    {
        $this->storeUsableToken(slug: null);
        $this->transport->queue(new Response(500, [], '<html></html>'));

        try {
            $this->client->uploadLogos(self::HOST, null, LogoImage::of(self::PNG));
            self::fail('The upload should have failed.');
        } catch (ApiException $exception) {
            self::assertNotInstanceOf(UploadRefusedException::class, $exception);
        }
        self::assertStringEndsWith('/console/dashboard', $this->transport->lastRequest()->url);
    }

    #[Test]
    public function theAddressItIsGivenGoesBeforeTheOneSignNetNames(): void
    {
        $config = new ClientConfig($this->config->baseUrl, $this->config->apiKey, uploadBaseUrl: 'https://up.test/');
        $this->transport->queueData(['message' => 'Logos updated successfully.']);
        $this->transport->queueJson(200, ApiFixtures::branding());
        $client = new ResellerClient($config, $this->transport, $this->store, $this->clock, $this->sleeper);

        $client->uploadLogos(self::HOST, null, LogoImage::of(self::PNG));
        $upload = $this->transport->lastRequest();
        $client->getBranding(self::HOST);

        self::assertSame('https://up.test/console/tenant/upload-logos', $upload->url);
        self::assertStringNotContainsString('name="logo"', (string) $upload->body);
        self::assertStringStartsWith($this->config->baseUrl . '/', $this->transport->lastRequest()->url);
    }

    /**
     * @return iterable<string, array{Response, class-string<ApiException>}>
     */
    public static function failedUploads(): iterable
    {
        yield 'a web page in front of the API' => [
            new Response(403, [], '<html></html>'),
            UploadRefusedException::class,
        ];
        yield 'an address that moved' => [new Response(301, [], ''), UploadRefusedException::class];
        yield 'an outage' => [new Response(502, [], '<html></html>'), ServerException::class];
        yield 'one of Sign.net\'s own refusals' => [
            new Response(400, [], '{"status":"Err","error":{"code":"INVALID_IMAGE","message":"x"}}'),
            ValidationException::class,
        ];
    }

    /**
     * @param class-string<ApiException> $exception
     */
    #[Test]
    #[DataProvider('failedUploads')]
    public function itTellsAnUploadTurnedAwayBeforeSignNet(Response $answer, string $exception): void
    {
        $this->transport->queue($answer);

        $this->expectException($exception);

        $this->client->uploadLogos(self::HOST, LogoImage::of(self::PNG), null);
    }

    #[Test]
    public function itUploadsNothingWithoutALogo(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->client->uploadLogos(self::HOST, null, null);
    }

    #[Test]
    public function itCopiesTheLogosOfAnotherPortal(): void
    {
        $this->transport->queueData(['copied' => ['logo' => true, 'loginLogo' => true]]);

        $this->client->copyLogos('from.acme.test', self::HOST);

        self::assertSame('POST /console/tenant/copy-logos', self::called($this->transport->lastRequest()));
        self::assertSame(
            '{"from":"from.acme.test","to":"sign.acme.test"}',
            $this->transport->lastRequest()->body,
        );
    }

    #[Test]
    public function itReadsAndChangesWhereNewOwnersAskForHelp(): void
    {
        $this->transport->queueData(['slug' => 'reseller.test', 'supportEmail' => null, 'supportUrl' => null]);
        $this->transport->queueData(['supportEmail' => 'help@reseller.test', 'supportUrl' => null]);

        $before = $this->client->getSupportContact();
        $after = $this->client->updateSupportContact(new SupportContact('help@reseller.test', null));

        self::assertSame([null, null], [$before->email, $before->url]);
        self::assertSame(['help@reseller.test', null], [$after->email, $after->url]);
        self::assertStringEndsWith('/reseller/support-contact', $this->transport->lastRequest()->url);
        self::assertSame(
            '{"supportEmail":"help@reseller.test","supportUrl":null}',
            $this->transport->lastRequest()->body,
        );
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function files(): iterable
    {
        yield 'PNG' => [self::PNG, 'image/png'];
        yield 'JPEG' => ["\xFF\xD8\xFF\xE0rest", 'image/jpeg'];
        yield 'GIF' => ['GIF89arest', 'image/gif'];
        yield 'SVG' => ['<svg viewBox="0 0 1 1"/>', 'image/svg+xml'];
        yield 'SVG after a declaration' => ["<?xml version=\"1.0\"?>\n<!-- made by -->\n<svg>", 'image/svg+xml'];
        yield 'WebP' => ["RIFF\x00\x00\x00\x00WEBPVP8 ", null];
        yield 'text' => ['svg', null];
        yield 'nothing' => ['', null];
    }

    #[Test]
    #[DataProvider('files')]
    public function itTellsAnImageByItsContents(string $contents, ?string $mimeType): void
    {
        self::assertSame($mimeType, LogoImage::of($contents)?->mimeType);
    }

    private static function called(Request $request): string
    {
        return $request->method . ' ' . $request->target();
    }
}
