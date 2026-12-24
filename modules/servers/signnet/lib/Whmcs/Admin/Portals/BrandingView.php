<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\ResellerApi\Model\Branding;
use SignNet\ResellerApi\Model\PortalColor;
use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Branding\BrandingForm;
use SignNet\Whmcs\Support\Html;
use SignNet\Whmcs\Support\Texts;

final class BrandingView
{
    /**
     * @param string $url Where the forms are submitted.
     */
    public static function render(string $url, Branding $branding): string
    {
        return '<h3>Logos</h3>' . self::logos($url, $branding) . '<h3>Colours</h3>' . self::colors($url, $branding);
    }

    private static function logos(string $url, Branding $branding): string
    {
        return AdminHtml::form(
            $url,
            AdminHtml::hidden('do', BrandingForm::REPLACE_LOGOS)
                . self::logo(
                    'Header and footer logo',
                    'logo',
                    self::image($branding->logoUrl, $branding->colors[PortalColor::TOP_BAR] ?? ''),
                    'Shown in the top bar and the footer, at up to 270 × 90 pixels.',
                )
                . self::logo(
                    'Sign-in page logo',
                    'sign_in_logo',
                    self::image($branding->signInLogoUrl),
                    'Shown where people sign in, at up to 500 × 500 pixels.',
                )
                . '<p class="help-block">PNG, JPEG, GIF or SVG, each at most 1 MB.</p>'
                . AdminHtml::submit('Upload'),
            ['enctype' => 'multipart/form-data'],
        );
    }

    private static function logo(string $label, string $name, string $imageHtml, string $help): string
    {
        return AdminHtml::field($label, $imageHtml . AdminHtml::input($name, '', [
            'type' => 'file',
            'class' => '',
            'accept' => 'image/png,image/jpeg,image/gif,image/svg+xml',
        ]), $help);
    }

    /**
     * Sign.net does not show its logos to a browser that says another site's page asked for them. A replaced logo
     * keeps its address, so the browser is made to fetch it again.
     *
     * @param string $background What the portal draws it on, which a light logo needs.
     */
    private static function image(string $url, string $background = ''): string
    {
        return sprintf(
            '<p><img src="%s" alt="" referrerpolicy="no-referrer" style="max-width:270px;max-height:180px%s"></p>',
            Html::escape($url . '?v=' . time()),
            $background === '' ? '' : ';padding:8px;background:' . Html::escape($background),
        );
    }

    private static function colors(string $url, Branding $branding): string
    {
        $fields = '';
        foreach (BrandingForm::colors() as $name => [$label, $hint]) {
            $color = $branding->colors[$name] ?? '';
            $fields .= AdminHtml::field($label, self::picker($name, $color, $label), $hint)
                . AdminHtml::hidden('shown[' . $name . ']', $color);
        }

        return AdminHtml::form(
            $url,
            AdminHtml::hidden('do', BrandingForm::CHANGE_COLORS) . $fields . AdminHtml::submit('Save colours'),
        );
    }

    /**
     * The colour in hex, and beside it the browser's own picker, which fills it in. A picker always shows some colour,
     * so it is dimmed when there is none.
     */
    private static function picker(string $name, string $color, string $label): string
    {
        return '<div style="display:flex;gap:8px;align-items:center">'
            . AdminHtml::input('colors[' . $name . ']', $color, [
                'maxlength' => '7',
                'pattern' => BrandingForm::COLOR_PATTERN,
                'title' => (new Texts())->get('signnet_colour_format'),
                'required' => $name !== PortalColor::FOOTER,
                'style' => 'max-width:140px',
            ])
            . '<input type="color" aria-label="' . Html::escape('Pick the colour: ' . $label) . '" value="'
            . Html::escape(PortalColor::sixDigits($color)) . '"' . ($color === '' ? ' style="opacity:.3"' : '')
            . ' oninput="this.previousElementSibling.value=this.value;this.style.opacity=1"></div>';
    }
}
