<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\ResellerApi\Model\DnsRecord;
use SignNet\ResellerApi\Model\DomainSetup;

/**
 * A portal's domain setup as the plugin stores and shows it (ServiceLink::$domainSetup): the furthest its address
 * has got.
 *
 * Sign.net also answers "not attached" and "not verified", with general-purpose records, when it cannot read its
 * hosting for a moment, and nothing in the answer tells that from a real change. So the link never goes back on an
 * address that was attached, or live, while it names that portal.
 */
final class DomainState
{
    /**
     * @return array{
     *     attached: bool,
     *     verified: bool,
     *     records: list<array{type: string, name: string, value: string}>,
     *     note: string|null,
     * }
     */
    public static function toArray(DomainSetup $setup): array
    {
        return [
            'attached' => $setup->attached,
            'verified' => $setup->verified,
            'records' => array_map(
                static fn (DnsRecord $record): array => [
                    'type' => $record->type,
                    'name' => $record->name,
                    'value' => $record->value,
                ],
                $setup->records,
            ),
            'note' => $setup->note,
        ];
    }

    /**
     * The domain setup to keep, once Sign.net has answered with $answer, of a portal whose link holds $stored.
     *
     * @param array<string, mixed>|null $stored
     *
     * @return array<string, mixed>
     */
    public static function furthest(?array $stored, DomainSetup $answer): array
    {
        $now = self::toArray($answer);

        return $stored !== null && self::progress($stored) > self::progress($now) ? $stored : $now;
    }

    /**
     * @param array<string, mixed> $setup
     */
    private static function progress(array $setup): int
    {
        return match (true) {
            self::isReady($setup) => 2,
            ($setup['attached'] ?? null) === true => 1,
            default => 0,
        };
    }

    /**
     * Whether the portal opens at its address: Sign.net has attached it, and its DNS is verified.
     *
     * @param array<string, mixed>|null $setup
     */
    public static function isReady(?array $setup): bool
    {
        return ($setup['attached'] ?? null) === true && ($setup['verified'] ?? null) === true;
    }

    /**
     * The DNS records the customer still has to create: none once the DNS is verified.
     *
     * @param array<string, mixed>|null $setup
     *
     * @return list<array{type: string, name: string, value: string}>
     */
    public static function recordsToCreate(?array $setup): array
    {
        return ($setup['verified'] ?? null) === true ? [] : self::records($setup);
    }

    /**
     * The DNS records in a domain setup, skipping anything malformed. A name can hold only one CNAME, so where
     * Sign.net lists several for a name they are alternatives in order of preference, and only the first is given.
     *
     * @param array<string, mixed>|null $setup
     *
     * @return list<array{type: string, name: string, value: string}>
     */
    public static function records(?array $setup): array
    {
        $records = [];
        $cnameNames = [];
        foreach (is_array($setup['records'] ?? null) ? $setup['records'] : [] as $record) {
            if (!self::isRecord($record)) {
                continue;
            }
            if (strcasecmp($record['type'], 'CNAME') === 0) {
                $name = strtolower(rtrim($record['name'], '.'));
                if (isset($cnameNames[$name])) {
                    continue;
                }
                $cnameNames[$name] = true;
            }
            $records[] = ['type' => $record['type'], 'name' => $record['name'], 'value' => $record['value']];
        }

        return $records;
    }

    /**
     * @phpstan-assert-if-true array{type: string, name: string, value: string} $record
     */
    private static function isRecord(mixed $record): bool
    {
        return is_array($record)
            && is_string($record['type'] ?? null)
            && is_string($record['name'] ?? null)
            && is_string($record['value'] ?? null);
    }
}
