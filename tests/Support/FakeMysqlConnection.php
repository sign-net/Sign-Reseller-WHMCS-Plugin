<?php

declare(strict_types=1);

namespace SignNet\Tests\Support;

use Illuminate\Database\MySqlConnection;
use WHMCS\Database\Capsule;

/**
 * One request's connection to a MySQL server that knows nothing but named locks, which its
 * connections share as MySQL's do. Nothing waits: a lock another connection holds is refused at once.
 */
final class FakeMysqlConnection extends MySqlConnection
{
    /** @var list<int> How many seconds each lock it asked for might be waited for. */
    public array $lockWaits = [];

    /**
     * @param \ArrayObject<string, self> $heldLocks The server's: a lock's name => the connection holding it.
     */
    private function __construct(string $database, private readonly \ArrayObject $heldLocks, string $driver)
    {
        parent::__construct(static fn (): mixed => null, $database, '', ['driver' => $driver]);
    }

    /**
     * Makes the database of the WHMCS that runs from now on $database, on the server holding $heldLocks.
     *
     * @param \ArrayObject<string, self> $heldLocks
     */
    public static function open(string $database, \ArrayObject $heldLocks, string $driver = 'mysql'): self
    {
        $connection = new self($database, $heldLocks, $driver);
        $capsule = new Capsule();
        $capsule->addConnection(['driver' => 'mysql']);
        $capsule->getDatabaseManager()->extend('default', static fn (): self => $connection);
        $capsule->setAsGlobal();

        return $connection;
    }

    /**
     * GET_LOCK(name, seconds to wait).
     *
     * @param array<mixed> $bindings
     */
    public function selectOne($query, $bindings = [], $useReadPdo = true): object
    {
        $name = (string) $bindings[0];
        $this->lockWaits[] = (int) $bindings[1];
        $this->heldLocks[$name] ??= $this;

        return (object) ['acquired' => $this->heldLocks[$name] === $this ? 1 : 0];
    }

    /**
     * RELEASE_LOCK(name).
     *
     * @param array<mixed> $bindings
     *
     * @return array<mixed>
     */
    public function select($query, $bindings = [], $useReadPdo = true): array
    {
        unset($this->heldLocks[(string) $bindings[0]]);

        return [];
    }
}
