<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Provisioning;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\Whmcs\Provisioning\DomainState;

final class DomainStateTest extends TestCase
{
    #[Test]
    public function aNameIsGivenItsFirstCnameOnlyWhateverItsCaseOrTrailingDot(): void
    {
        $records = DomainState::recordsToCreate(self::pending(
            self::record('CNAME', 'sign.acme.test', 'first.example.net'),
            self::record('cname', 'Sign.Acme.test.', 'second.example.net'),
            self::record('CNAME', 'www.acme.test', 'other.example.net'),
        ));

        self::assertSame([
            self::record('CNAME', 'sign.acme.test', 'first.example.net'),
            self::record('CNAME', 'www.acme.test', 'other.example.net'),
        ], $records, 'A name can hold only one CNAME; the rest are alternatives.');
    }

    #[Test]
    public function recordsOfEveryOtherTypeAreKeptThoughTheyShareAName(): void
    {
        $listed = [
            self::record('A', 'acme.test', '192.0.2.1'),
            self::record('A', 'acme.test', '192.0.2.2'),
            self::record('AAAA', 'acme.test', '2001:db8::1'),
            self::record('TXT', 'acme.test', 'token'),
            self::record('TXT', 'acme.test', 'other-token'),
            self::record('CNAME', 'acme.test', 'first.example.net'),
        ];

        self::assertSame($listed, DomainState::recordsToCreate(self::pending(...$listed)));
    }

    #[Test]
    public function nothingIsLeftToCreateOnceTheDnsIsVerified(): void
    {
        $setup = self::pending(self::record('CNAME', 'sign.acme.test', 'first.example.net'));

        self::assertSame([], DomainState::recordsToCreate(['verified' => true] + $setup));
    }

    #[Test]
    public function aStoredSetupThatIsMissingOrMalformedHasNoRecords(): void
    {
        self::assertSame([], DomainState::recordsToCreate(null));
        self::assertSame([], DomainState::recordsToCreate(['records' => 'none']));
        self::assertSame([], DomainState::recordsToCreate(['records' => [['type' => 'A'], 'CNAME']]));
    }

    #[Test]
    public function anAddressIsReadyOnceItIsAttachedAndItsDnsIsVerified(): void
    {
        $setup = self::pending();

        self::assertTrue(DomainState::isReady(['verified' => true] + $setup));
        self::assertFalse(DomainState::isReady($setup));
        self::assertFalse(DomainState::isReady(['attached' => false, 'verified' => true] + $setup));
        self::assertFalse(DomainState::isReady(null), 'Nothing is known of it yet.');
    }

    /**
     * An address Sign.net has attached, whose DNS is not in place yet.
     *
     * @param array{type: string, name: string, value: string} ...$records
     *
     * @return array<string, mixed>
     */
    private static function pending(array ...$records): array
    {
        return ['attached' => true, 'verified' => false, 'records' => array_values($records), 'note' => null];
    }

    /**
     * @return array{type: string, name: string, value: string}
     */
    private static function record(string $type, string $name, string $value): array
    {
        return ['type' => $type, 'name' => $name, 'value' => $value];
    }
}
