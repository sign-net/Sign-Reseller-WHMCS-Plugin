<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * What the client area tells a customer. WHMCS renders the template, so only its words are checked here.
 */
final class ClientAreaTemplateTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../../modules/servers/signnet/templates/overview.tpl';

    #[Test]
    public function itPromisesOnlyWhatThePortalsOrganisationPageOffers(): void
    {
        $words = (string) preg_replace('/\s+/', ' ', (string) file_get_contents(self::TEMPLATE));

        self::assertStringContainsString(
            'administrators can change its colours and logos, and invite and remove people, on its Organisation page.',
            $words,
        );
    }
}
