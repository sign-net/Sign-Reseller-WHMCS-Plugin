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
    /** What Sign.net lists while it cannot read its hosting. */
    private const GUESSED = [['type' => 'CNAME', 'name' => 'sign.acme.test', 'value' => 'guess.example.net']];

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

    #[Test]
    public function itSaysThatAnAddressWasLiveWhenSignNetCannotConfirmItNow(): void
    {
        $domain = self::domain(
            ['attached' => false, 'verified' => false, 'records' => self::GUESSED, 'note' => 'Could not read it.'],
            ['attached' => true, 'verified' => true, 'records' => self::RECORDS, 'note' => null],
        );

        self::assertStringContainsString('Live before; Sign.net cannot confirm its DNS right now', $domain);
        self::assertStringContainsString('Could not read it.', $domain);
        self::assertStringNotContainsString('Not attached', $domain);
        self::assertStringContainsString('first.example.net', $domain, 'The record that was in place.');
        self::assertStringNotContainsString('guess.example.net', $domain);
    }

    #[Test]
    public function itGivesSignNetsReasonForAnAddressThatHasNoRecordsYet(): void
    {
        $domain = self::domain(
            ['attached' => false, 'verified' => false, 'records' => [], 'note' => 'The address is still being added.'],
        );

        self::assertStringContainsString('Not attached', $domain);
        self::assertStringContainsString('The address is still being added.', $domain);
        self::assertStringNotContainsString('<table', $domain);
    }

    #[Test]
    public function itEscapesWhatSignNetSaysOfTheDomain(): void
    {
        $record = ['type' => '<i>CNAME', 'name' => '<i>sign.acme.test', 'value' => '<i>first.example.net'];

        $domain = self::domain(['attached' => false, 'verified' => false, 'records' => [$record], 'note' => '<i>Why.']);

        self::assertStringNotContainsString('<i>', $domain);
        self::assertSame(4, substr_count($domain, '&lt;i&gt;'));
    }

    /**
     * The Domain field of a portal whose domain setup Sign.net reports as $setup, while its link holds $stored.
     *
     * @param array<string, mixed> $setup
     * @param array<string, mixed>|null $stored
     */
    private static function domain(array $setup, ?array $stored = null): string
    {
        $link = new ServiceLink(
            serviceId: 7,
            serverId: 1,
            tenantId: 'tenant-1',
            hostname: 'sign.acme.test',
            domainSetup: $stored,
        );
        $label = PrivateLabel::fromArray(['domainSetup' => $setup] + ApiFixtures::privateLabel());

        return AdminTab::fields($link, $label, null, 'Active')['Domain'];
    }
}
