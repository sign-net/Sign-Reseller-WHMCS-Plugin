<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Module\AdminTab;

/**
 * The service page's Domain and Owner fields.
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

    #[Test]
    public function itPointsOutAnOwnerWhoIsNotTheServicesClient(): void
    {
        $owner = self::owner('ada@acme.test', 'grace@acme.test');

        self::assertStringStartsWith('Ada Lovelace &lt;ada@acme.test&gt;<br>', $owner);
        self::assertStringContainsString(
            "This is not the client's email address. Only the owner can hand the portal to someone else, on the "
                . "portal's Organisation page.",
            $owner,
        );
    }

    #[Test]
    #[DataProvider('theClientsOwnAddress')]
    public function itSaysNothingAboutAnOwnerWhoIsTheClient(string $ownerEmail, string $clientEmail): void
    {
        self::assertStringEndsWith('&gt;', self::owner($ownerEmail, $clientEmail));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function theClientsOwnAddress(): iterable
    {
        yield 'typed in another case' => ['ada@acme.test', 'Ada@Acme.test'];
        yield 'as WHMCS encodes it' => ["ada.o'neil@acme.test", 'ada.o&#039;neil@acme.test'];
    }

    /**
     * @param array<string, int|null>|null $uploads
     */
    #[Test]
    #[DataProvider('logoUploads')]
    public function itSaysWhereAPortalMayStillShowSignNetsLogo(?array $uploads, ?string $places): void
    {
        $link = new ServiceLink(7, 1, 'tenant-1', hostname: 'sign.acme.test', state: ServiceLink::STATE_ACTIVE);
        $label = PrivateLabel::fromArray(['branding' => $uploads] + ApiFixtures::privateLabel());

        $fields = AdminTab::fields($link, $label, null, false, null, 'Active', 'ada@acme.test');

        self::assertSame($places === null ? null : '<span class="label label-warning">Not uploaded</span> '
            . 'Sign.net has no record of a logo uploaded for the portal&#039;s ' . $places
            . ', so it may show Sign.net&#039;s own there.', $fields['Logos'] ?? null);
    }

    /**
     * @return iterable<string, array{array<string, int|null>|null, string|null}>
     */
    public static function logoUploads(): iterable
    {
        yield 'both uploaded' => [['logoUploadedAt' => 1, 'loginLogoUploadedAt' => 1], null];
        yield 'neither' => [['logoUploadedAt' => null, 'loginLogoUploadedAt' => null], 'header or sign-in page'];
        yield 'only the header\'s' => [['logoUploadedAt' => 1, 'loginLogoUploadedAt' => null], 'sign-in page'];
        yield 'not said' => [null, null];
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

        return AdminTab::fields($link, $label, null, false, null, 'Active', 'ada@acme.test')['Domain'];
    }

    /**
     * The Owner field of a portal owned by $ownerEmail, on the service of the client at $clientEmail.
     */
    private static function owner(string $ownerEmail, string $clientEmail): string
    {
        $link = new ServiceLink(7, 1, 'tenant-1', hostname: 'sign.acme.test', state: ServiceLink::STATE_ACTIVE);
        $owner = ['userId' => 'u-1', 'email' => $ownerEmail, 'firstName' => 'Ada', 'lastName' => 'Lovelace'];
        $label = PrivateLabel::fromArray(['owner' => $owner] + ApiFixtures::privateLabel());

        return AdminTab::fields($link, $label, null, false, null, 'Active', $clientEmail)['Owner'];
    }
}
