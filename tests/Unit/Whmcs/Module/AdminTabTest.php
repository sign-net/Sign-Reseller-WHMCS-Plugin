<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Module\AdminTab;

/**
 * The service page's Domain field.
 */
final class AdminTabTest extends TestCase
{
    /** What Sign.net lists for one name: a CNAME, another it would take instead, and a TXT record beside them. */
    private const RECORDS = [
        ['type' => 'CNAME', 'name' => 'sign.acme.test', 'value' => 'first.example.net'],
        ['type' => 'CNAME', 'name' => 'sign.acme.test', 'value' => 'second.example.net'],
        ['type' => 'TXT', 'name' => 'sign.acme.test', 'value' => 'token'],
    ];

    #[Test]
    public function itListsOneCnamePerNameBecauseANameHoldsOnlyOne(): void
    {
        $domain = self::domain(['attached' => true, 'verified' => false, 'records' => self::RECORDS]);

        self::assertStringContainsString('DNS pending', $domain);
        self::assertStringContainsString('first.example.net', $domain);
        self::assertStringNotContainsString('second.example.net', $domain);
        self::assertStringContainsString('token', $domain);
    }

    #[Test]
    public function itListsNoRecordsOnceTheDnsIsVerified(): void
    {
        $domain = self::domain(['attached' => true, 'verified' => true, 'records' => self::RECORDS]);

        self::assertSame('<span class="label label-success">Live</span>', $domain);
    }

    /**
     * The Domain field of a portal whose domain setup Sign.net reports as $setup.
     *
     * @param array<string, mixed> $setup
     */
    private static function domain(array $setup): string
    {
        $link = new ServiceLink(serviceId: 7, serverId: 1, tenantId: 'tenant-1', hostname: 'sign.acme.test');
        $label = PrivateLabel::fromArray(['domainSetup' => $setup] + ApiFixtures::privateLabel());

        return AdminTab::fields($link, $label, null, 'Active')['Domain'];
    }
}
