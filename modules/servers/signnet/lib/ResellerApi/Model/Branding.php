<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Model;

use SignNet\ResellerApi\Internal\Payload;

/**
 * How a portal looks to everyone who opens it: its name, colours and logos.
 */
final class Branding
{
    /**
     * @param array<string, string|null> $colors A PortalColor name => hex. The footer's is null while it has the
     *     colour of the portal's own design.
     */
    public function __construct(
        public readonly string $appName,
        public readonly string $logoUrl,
        public readonly string $signInLogoUrl,
        public readonly array $colors,
    ) {
    }

    /**
     * @param array<mixed> $data
     *
     * @throws \UnexpectedValueException When a required field is missing or mistyped.
     */
    public static function fromArray(array $data): self
    {
        $payload = Payload::of($data);
        $branding = $payload->object('branding');
        $colors = $payload->object('colors');

        return new self(
            $branding->string('appName'),
            $branding->string('logo'),
            $branding->string('loginLogo'),
            [
                PortalColor::PRIMARY => $colors->string('primary'),
                PortalColor::PRIMARY_TEXT => $colors->string('primaryForeground'),
                PortalColor::ACCENT => $colors->string('accent'),
                PortalColor::ACCENT_TEXT => $colors->string('accentForeground'),
                PortalColor::TOP_BAR => $colors->string('appBarBackground'),
                PortalColor::FOOTER => $colors->stringOrNull('footerBackground'),
            ],
        );
    }
}
