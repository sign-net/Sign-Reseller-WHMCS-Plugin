<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Branding;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\Tests\Support\Upload;
use SignNet\Whmcs\Branding\BrandingException;
use SignNet\Whmcs\Branding\UploadedLogo;

final class UploadedLogoTest extends TestCase
{
    private const PNG = "\x89PNG\r\n\x1A\nrest of the image";

    #[Test]
    public function itReadsAChosenImage(): void
    {
        $logo = UploadedLogo::read(['name' => 'logo.txt', 'type' => 'text/plain'] + Upload::of(self::PNG));

        self::assertSame('image/png', $logo?->mimeType);
        self::assertSame(self::PNG, $logo->contents);
    }

    #[Test]
    public function itReadsNothingWhereNoFileWasChosen(): void
    {
        self::assertNull(UploadedLogo::read(null));
        self::assertNull(UploadedLogo::read([
            'name' => '',
            'type' => '',
            'tmp_name' => '',
            'error' => UPLOAD_ERR_NO_FILE,
            'size' => 0,
        ]));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refusals(): iterable
    {
        $tooLarge = 'A logo can be at most 1 MB, so nothing was changed.';
        $notReceived = 'The logo did not arrive whole, so nothing was changed. Try again.';
        yield 'larger than PHP takes' => [['error' => UPLOAD_ERR_INI_SIZE], $tooLarge];
        yield 'larger than Sign.net takes' => [
            ['size' => 1] + Upload::of(self::PNG . str_repeat('.', 1_000_000)),
            $tooLarge,
        ];
        yield 'cut short' => [['error' => UPLOAD_ERR_PARTIAL], $notReceived];
        yield 'not a file' => [['error' => UPLOAD_ERR_OK, 'tmp_name' => '/nowhere/logo.png'], $notReceived];
        yield 'several files at once' => [
            ['error' => [UPLOAD_ERR_OK], 'tmp_name' => ['/nowhere/logo.png']],
            $notReceived,
        ];
        yield 'no image' => [
            ['type' => 'image/png'] + Upload::of('<?php'),
            'A logo must be a PNG, JPEG, GIF or SVG image, so nothing was changed.',
        ];
    }

    /**
     * @param array<string, mixed> $file
     */
    #[Test]
    #[DataProvider('refusals')]
    public function itRefusesAnythingElse(array $file, string $message): void
    {
        $this->expectException(BrandingException::class);
        $this->expectExceptionMessage($message);

        UploadedLogo::read($file);
    }
}
