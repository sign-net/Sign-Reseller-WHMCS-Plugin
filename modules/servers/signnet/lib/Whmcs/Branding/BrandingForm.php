<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Branding;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Model\PortalColor;
use SignNet\ResellerApi\ResellerClient;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Support\Notice;
use SignNet\Whmcs\Support\Submitted;

/**
 * The forms that change how a portal looks, the same for a customer as for an administrator: its colours, and its
 * logos.
 */
final class BrandingForm
{
    public const CHANGE_COLORS = 'colors';
    public const REPLACE_LOGOS = 'logos';

    /** What the browser lets a colour's field hold, and what it says of anything else. */
    public const COLOR_PATTERN = '#([0-9A-Fa-f]{3}){1,2}';
    public const COLOR_FORMAT = 'A colour in hex, such as #1976d2';

    /** Colour => what it is called, and where the portal uses it. */
    public const COLORS = [
        PortalColor::PRIMARY => ['Primary', 'Buttons and key highlights'],
        PortalColor::PRIMARY_TEXT => ['Text on primary', 'Text on primary buttons'],
        PortalColor::ACCENT => ['Accent', 'Hover background of secondary buttons'],
        PortalColor::ACCENT_TEXT => ['Text on accent', 'Text on the accent background'],
        PortalColor::TOP_BAR => ['Top bar', 'Background of the top navigation bar'],
        PortalColor::FOOTER => ['Footer', 'Background of the footer. Leave it empty for your portal\'s own design.'],
    ];

    /**
     * @param ResellerClient $client With the address logos are uploaded to.
     * @param int $clientId Whose service the portal is.
     */
    public function __construct(
        private readonly ResellerClient $client,
        private readonly ServiceLink $link,
        private readonly int $clientId,
    ) {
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
            return Notice::notDone($refusal->getMessage());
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
        foreach (self::COLORS as $name => [$label]) {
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

        return Notice::done('The colours were saved. The portal may take up to 5 minutes to show them.');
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
        return Notice::done($header !== null && $signIn !== null
            ? 'The logos were saved. A browser that showed the old ones lately may go on showing them for a few hours.'
            : 'The logo was saved. A browser that showed the old one lately may go on showing it for a few hours.');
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
