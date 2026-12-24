<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Db;

use WHMCS\Database\Capsule;

/**
 * Short-lived answers from Sign.net, so an admin page or a retry does not call it again, and
 * claims on doing something at most once in a while.
 *
 * An answer the database fails to keep, or to find again, is one to ask Sign.net for again. That
 * is no reason to lose the page it was for, so only claim() reports such a failure.
 */
final class Cache
{
    /** @return array<mixed>|null */
    public static function get(string $key): ?array
    {
        $row = self::attempt(
            static fn (): ?array => Rows::first(Capsule::table(Schema::CACHE)->where('cache_key', $key)),
        );
        if ($row === null || (int) $row['expires_at'] < time()) {
            return null;
        }
        $payload = json_decode((string) $row['payload'], true);

        return is_array($payload) ? $payload : null;
    }

    /**
     * Two processes may store the same key at the same moment: both succeed, and one of their two
     * answers is kept, each as fresh as the other.
     *
     * @param array<mixed> $payload
     */
    public static function put(string $key, array $payload, int $ttlSeconds): void
    {
        $entry = ['payload' => (string) json_encode($payload), 'expires_at' => time() + $ttlSeconds];
        self::attempt(static function () use ($key, $entry): void {
            if (Capsule::table(Schema::CACHE)->where('cache_key', $key)->update($entry) === 0) {
                Capsule::table(Schema::CACHE)->insertOrIgnore(['cache_key' => $key] + $entry);
            }
        });
    }

    public static function forget(string $key): void
    {
        self::attempt(static fn (): int => Capsule::table(Schema::CACHE)->where('cache_key', $key)->delete());
    }

    /**
     * Takes $key for $ttlSeconds unless someone holds it. The write is the check, so of two processes
     * asking at the same moment only one is given it. A claim that has ended is replaced rather than
     * deleted first: a delete that meets another process's insert can end in a deadlock.
     */
    public static function claim(string $key, int $ttlSeconds): bool
    {
        $now = time();
        $claim = ['payload' => '[]', 'expires_at' => $now + $ttlSeconds];
        $ended = Capsule::table(Schema::CACHE)->where('cache_key', $key)->where('expires_at', '<', $now);

        return $ended->update($claim) === 1
            || Capsule::table(Schema::CACHE)->insertOrIgnore(['cache_key' => $key] + $claim) === 1;
    }

    /**
     * Deletes what expired an hour ago or more. Some of it names people, and nothing reads it again. What ended just
     * now may be claimed again this very moment, which can end in a deadlock.
     */
    public static function prune(): void
    {
        $longExpired = Capsule::table(Schema::CACHE)->where('expires_at', '<', time() - 3_600);
        self::attempt(static fn (): int => $longExpired->delete());
    }

    /**
     * @template T
     *
     * @param \Closure(): T $statement
     *
     * @return T|null Null too when the database failed.
     */
    private static function attempt(\Closure $statement): mixed
    {
        try {
            return $statement();
        } catch (\PDOException) {
            return null;
        }
    }
}
