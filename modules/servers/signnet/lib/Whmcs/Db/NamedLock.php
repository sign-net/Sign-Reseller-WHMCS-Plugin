<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Db;

use WHMCS\Database\Capsule;

/**
 * A lock shared by every PHP process WHMCS runs — web requests, the cron and
 * the module queue — using MySQL's and MariaDB's GET_LOCK. On the SQLite the
 * tests use, which has none, it runs the work unlocked.
 */
final class NamedLock
{
    /**
     * Runs `$work` holding the lock, or answers null without running it when the
     * lock is still held by someone else after `$waitSeconds`.
     *
     * @template T
     * @param callable(): T $work
     * @return T|null
     */
    public static function run(string $name, int $waitSeconds, callable $work): mixed
    {
        $connection = Capsule::connection();
        if ($connection->getDriverName() === 'sqlite') {
            return $work();
        }
        $key = self::key($connection->getDatabaseName(), $name);
        $acquired = $connection->selectOne('SELECT GET_LOCK(?, ?) AS acquired', [$key, $waitSeconds]);
        if ((int) ($acquired->acquired ?? 0) !== 1) {
            return null;
        }
        try {
            return $work();
        } finally {
            $connection->select('SELECT RELEASE_LOCK(?)', [$key]);
        }
    }

    /**
     * MySQL's lock names belong to the whole database server and hold at most 64 characters. This one
     * is made from the database's name too, so that two WHMCS installations on one server never wait
     * for each other.
     */
    private static function key(string $database, string $name): string
    {
        return 'signnet:' . substr(hash('sha256', $database . "\n" . $name), 0, 48);
    }
}
