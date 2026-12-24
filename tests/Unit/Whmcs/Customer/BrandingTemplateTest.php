<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Customer;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * What templates/branding.tpl must keep and nothing else would miss, since the tests have no Smarty to render it.
 */
final class BrandingTemplateTest extends TestCase
{
    private string $template;

    protected function setUp(): void
    {
        $this->template = (string) file_get_contents(
            __DIR__ . '/../../../../modules/servers/signnet/templates/branding.tpl',
        );
    }

    #[Test]
    public function itSendsTheLogosThatWereChosen(): void
    {
        self::assertStringContainsString(' enctype="multipart/form-data"', $this->template);
    }

    #[Test]
    public function theBrowserAsksForTheLogosWithoutNamingThePage(): void
    {
        self::assertSame(2, substr_count($this->template, '<img '));
        self::assertSame(
            2,
            substr_count($this->template, ' referrerpolicy="no-referrer"'),
            'Sign.net refuses them otherwise.',
        );
    }

    #[Test]
    public function theBrowserKeepsAFormWithAMistypedColour(): void
    {
        self::assertStringContainsString(' pattern="{$signnet.branding.colorPattern|escape}"', $this->template);
        self::assertStringContainsString('{if $color.isRequired} required{/if}', $this->template);
    }

    #[Test]
    public function aColourKeepsItsHashInFrontOnAPageReadFromTheRight(): void
    {
        self::assertStringContainsString('<input type="text" dir="ltr" ', $this->template);
    }
}
