<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Model;

/**
 * An image to upload as a portal's logo. Its type is read from its contents: what its file is called, or what a
 * browser says of it, may be wrong.
 */
final class LogoImage
{
    /** The largest image Sign.net takes. */
    public const MAX_BYTES = 1_000_000;

    private const SIGNATURES = [
        "\x89PNG\r\n\x1A\n" => 'image/png',
        "\xFF\xD8\xFF" => 'image/jpeg',
        'GIF87a' => 'image/gif',
        'GIF89a' => 'image/gif',
    ];

    /** An SVG may begin with a declaration and comments, which are far shorter than this. */
    private const SVG_START_BYTES = 8_192;

    private function __construct(public readonly string $contents, public readonly string $mimeType)
    {
    }

    /**
     * @return self|null Null for anything but a PNG, JPEG, GIF or SVG image.
     */
    public static function of(string $contents): ?self
    {
        foreach (self::SIGNATURES as $signature => $mimeType) {
            if (str_starts_with($contents, $signature)) {
                return new self($contents, $mimeType);
            }
        }

        return preg_match('/<svg[\s>]/i', substr($contents, 0, self::SVG_START_BYTES)) === 1
            ? new self($contents, 'image/svg+xml')
            : null;
    }
}
