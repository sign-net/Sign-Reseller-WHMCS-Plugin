<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\Whmcs\Support\Texts;

/**
 * What the client area tells a customer, and what templates/overview.tpl must keep and nothing else would miss, since
 * the tests have no Smarty to render it.
 */
final class ClientAreaTemplateTest extends TestCase
{
    #[Test]
    public function itPromisesOnlyWhatThePortalsOrganisationPageOffers(): void
    {
        self::assertStringContainsString(
            'administrators can change its colours and logos, and invite and remove people, on its Organisation page.',
            (new Texts())->get('signnet_overview_organisation_help'),
        );
    }

    #[Test]
    public function itShowsNamesAndAddressesInOrderOnAPageReadFromTheRight(): void
    {
        self::assertStringContainsString('<code dir="ltr">{$record.name|escape}</code>', self::template());
        self::assertStringContainsString('<code dir="ltr">{$record.value|escape}</code>', self::template());
        self::assertStringContainsString('<bdi>{$addon.name|escape}</bdi>', self::template());
    }

    #[Test]
    public function itShowsEachItemOfThePackageInOneText(): void
    {
        self::assertStringContainsString('<li>{$item.text|escape}</li>', self::template());
    }

    private static function template(): string
    {
        return (string) file_get_contents(__DIR__ . '/../../../../modules/servers/signnet/templates/overview.tpl');
    }
}
