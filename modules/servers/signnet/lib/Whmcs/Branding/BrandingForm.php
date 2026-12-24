<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Branding;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Model\PortalColor;
use SignNet\ResellerApi\ResellerClient;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Support\Notice;
use SignNet\Whmcs\Support\Submitted;
use SignNet\Whmcs\Support\Texts;

/**
 * The forms that change how a portal looks, the same for a customer as for an administrator: its colours, and its
 * logos.
 */
final class BrandingForm
{
    public const CHANGE_COLORS = 'colors';
    public const REPLACE_LOGOS = 'logos';

    /** What the browser lets a colour's field hold. */
    public const COLOR_PATTERN = '#([0-9A-Fa-f]{3}){1,2}';

    /** Colour => what it is called, and where the portal uses it. */
    private const COLORS = [
        PortalColor::PRIMARY => ['signnet_colour_primary', 'signnet_colour_primary_hint'],
        PortalColor::PRIMARY_TEXT => ['signnet_colour_primary_text', 'signnet_colour_primary_text_hint'],
        PortalColor::ACCENT => ['signnet_colour_accent', 'signnet_colour_accent_hint'],
        PortalColor::ACCENT_TEXT => ['signnet_colour_accent_text', 'signnet_colour_accent_text_hint'],
        PortalColor::TOP_BAR => ['signnet_colour_top_bar', 'signnet_colour_top_bar_hint'],
        PortalColor::FOOTER => ['signnet_colour_footer', 'signnet_colour_footer_hint'],
    ];

    /**
     * @param ResellerClient $client With the address logos are uploaded to.
     * @param int $clientId Whose service the portal is.
     * @param Texts $texts What to say it in.
     */
    public function __construct(
        private readonly ResellerClient $client,
        private readonly ServiceLink $link,
        private readonly int $clientId,
        private readonly Texts $texts = new Texts(),
    ) {
    }

    /**
     * @return array<string, array{string, string}> Colour => what it is called, and where the portal uses it.
     */
    public static function colors(Texts $texts = new Texts()): array
    {
        return array_map(
            static fn (array $keys): array => [$texts->get($keys[0]), $texts->get($keys[1])],
            self::COLORS,
        );
    }

    /**
     * @param array<mixed> $form
     * @param array<mixed> $files What PHP says of the uploaded files ($_FILES).
     *
     * @throws ApiException
     */
    public function submit(array $form, array $files): ?Notice
    {
        try {
            return match (Submitted::text($form, 'do')) {
                self::CHANGE_COLORS => $this->changeColors($form),
                self::REPLACE_LOGOS => $this->replaceLogos($files),
                default => null,
            };
        } catch (BrandingException $refusal) {
            return Notice::notDone($refusal->in($this->texts));
        }
    }

    /**
     * Sends only the colours that differ from what the page showed, so one changed elsewhere since then is not put
     * back.
     *
     * @param array<mixed> $form
     */
    private function changeColors(array $form): Notice
    {
        $colors = Submitted::group($form, 'colors');
        $shown = Submitted::group($form, 'shown');
        $changed = [];
        foreach (self::colors($this->texts) as $name => [$label]) {
            $color = strtolower(Submitted::text($colors, $name));
            if ($color === strtolower(Submitted::text($shown, $name))) {
                continue;
            }
            $changed[$name] = match (true) {
                PortalColor::isHex($color) => $color,
                $color === '' && $name === PortalColor::FOOTER => null,
                default => throw BrandingException::notAColor($label),
            };
        }
        if ($changed === []) {
            throw BrandingException::nothingChanged();
        }
        $this->client->updateColors($this->link->hostname, $changed);
        $this->log('colours');

        return Notice::done($this->texts->get('signnet_branding_colours_saved'));
    }

    /**
     * @param array<mixed> $files
     */
    private function replaceLogos(array $files): Notice
    {
        $header = UploadedLogo::read($files['logo'] ?? null);
        $signIn = UploadedLogo::read($files['sign_in_logo'] ?? null);
        if ($header === null && $signIn === null) {
            throw BrandingException::noLogo();
        }
        $this->client->uploadLogos($this->link->hostname, $header, $signIn);
        $this->log('logos');

        // A logo keeps its address, and browsers keep the image that was there.
        return Notice::done($this->texts->get(
            $header !== null && $signIn !== null ? 'signnet_branding_logos_saved' : 'signnet_branding_logo_saved',
        ));
    }

    private function log(string $what): void
    {
        logActivity(sprintf(
            'Sign.net: the %s of the portal %s (service #%d) were changed.',
            $what,
            $this->link->hostname,
            $this->link->serviceId,
        ), $this->clientId);
    }
}
