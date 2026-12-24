<?php

declare(strict_types=1);

namespace SignNet\Tests\Support;

use Illuminate\Database\SQLiteConnection;
use WHMCS\Database\Capsule;

/**
 * MySQL's named locks on the tests' own database, which has none, so that the plugin takes its locks as it does
 * in a real WHMCS.
 */
final class MysqlLocks
{
    /** Whether another of WHMCS's requests holds every lock, for longer than this one waits. */
    public bool $areHeldElsewhere = false;

    /** What happens while this request waits for the next lock. */
    public ?\Closure $whileWaiting = null;

    /** @var array<string, true> The locks this request holds. */
    private array $held = [];

    public function __construct()
    {
        $pdo = Capsule::connection()->getPdo();
        $pdo->sqliteCreateFunction('GET_LOCK', $this->take(...), 2);
        $pdo->sqliteCreateFunction('RELEASE_LOCK', $this->release(...), 1);
        $capsule = new Capsule();
        $capsule->addConnection(['driver' => 'mysql', 'database' => ':memory:', 'prefix' => '']);
        $capsule->getDatabaseManager()->extend(
            'default',
            static fn (array $config): SQLiteConnection => new SQLiteConnection($pdo, ':memory:', '', $config),
        );
        $capsule->setAsGlobal();
        Capsule::connection()->beforeExecuting(function (string $query): void {
            if (str_contains($query, 'GET_LOCK')) {
                $this->wait();
            }
        });
    }

    public function isAnyHeld(): bool
    {
        return $this->held !== [];
    }

    private function wait(): void
    {
        $work = $this->whileWaiting;
        $this->whileWaiting = null;
        if ($work !== null) {
            $work();
        }
    }

    private function take(string $name): int
    {
        if ($this->areHeldElsewhere) {
            return 0;
        }
        $this->held[$name] = true;

        return 1;
    }

    private function release(string $name): int
    {
        unset($this->held[$name]);

        return 1;
    }
}
