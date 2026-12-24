<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Db;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use WHMCS\Database\Capsule;

/**
 * The plugin's own tables. Created by the addon's activate/upgrade and, so a
 * module call never runs before them, checked once per request by the server
 * module too. Every step is idempotent; nothing here ever drops a table.
 */
final class Schema
{
    public const SERVICES = 'mod_signnet_services';
    public const TOKENS = 'mod_signnet_tokens';
    public const CACHE = 'mod_signnet_cache';
    public const USAGE = 'mod_signnet_usage';

    private static bool $ensured = false;

    public static function ensure(): void
    {
        if (self::$ensured) {
            return;
        }
        self::install();
        self::$ensured = true;
    }

    public static function install(): void
    {
        self::installServices();
        self::installTokens();
        self::installCache();
        self::installUsage();
    }

    /** Each table is made as the first version made it; what later versions added is written once, below it. */
    private static function installServices(): void
    {
        if (!Capsule::schema()->hasTable(self::SERVICES)) {
            self::createTable(self::SERVICES, static function (Blueprint $table): void {
                $table->unsignedInteger('service_id')->primary();
                $table->unsignedInteger('server_id');
                $table->string('tenant_id', 32)->nullable()->unique();
                $table->string('hostname', 253)->default('');
                $table->string('portal_name', 255)->default('');
                $table->string('owner_email', 255)->default('');
                $table->string('state', 16)->default(ServiceLink::STATE_PENDING);
                $table->string('attempt_state', 16)->default(ServiceLink::ATTEMPT_NONE);
                $table->unsignedInteger('attempt_at')->nullable();
                $table->string('package_state', 16)->default(ServiceLink::PACKAGE_NONE);
                $table->text('held_warnings')->nullable();
                $table->unsignedInteger('approved_at')->nullable();
                $table->text('domain_json')->nullable();
                $table->text('last_error')->nullable();
                $table->unsignedInteger('created_at');
                $table->unsignedInteger('updated_at');
            });
        }

        self::addSuspendedOutsideAt();
        // The WHMCS order of the service each link was made for.
        self::addColumn(self::SERVICES, 'order_id', static function (Blueprint $table): void {
            $table->integer('order_id')->nullable();
        });
        self::recordServiceOrders();
        // When a suspend call whose answer never arrived was first sent.
        self::addColumn(self::SERVICES, 'suspend_attempt_at', static function (Blueprint $table): void {
            $table->unsignedInteger('suspend_attempt_at')->nullable();
        });
        // When the suspension WHMCS made began, in milliseconds as Sign.net gives it.
        self::addColumn(self::SERVICES, 'whmcs_suspended_at', static function (Blueprint $table): void {
            $table->unsignedBigInteger('whmcs_suspended_at')->nullable();
        });
        // How far past the allowance a held plan goes, which is what an approval covers.
        self::addColumn(self::SERVICES, 'held_excess', static function (Blueprint $table): void {
            $table->text('held_excess')->nullable();
        });
        // When an administrator last allowed Terminate to delete the portal.
        self::addColumn(self::SERVICES, 'deletion_allowed_at', static function (Blueprint $table): void {
            $table->unsignedInteger('deletion_allowed_at')->nullable();
        });
        // When Sign.net made a portal but could not send its owner the set-password email.
        self::addColumn(self::SERVICES, 'owner_not_emailed_at', static function (Blueprint $table): void {
            $table->unsignedInteger('owner_not_emailed_at')->nullable();
        });
        // The registration date of the service each link was made for, which tells services without an order apart.
        self::addColumn(self::SERVICES, 'registered_on', static function (Blueprint $table): void {
            $table->string('registered_on', 10)->nullable();
        });
        // When the latest provisioning call was sent; attempt_at keeps the first of those never answered.
        self::addColumn(self::SERVICES, 'last_attempt_at', static function (Blueprint $table): void {
            $table->unsignedInteger('last_attempt_at')->nullable();
        });
        self::addPortalDeletedAt();
    }

    private static function installTokens(): void
    {
        if (!Capsule::schema()->hasTable(self::TOKENS)) {
            self::createTable(self::TOKENS, static function (Blueprint $table): void {
                $table->string('fingerprint', 64)->primary();
                $table->text('access_token')->nullable();
                $table->text('scopes')->nullable();
                $table->unsignedInteger('expires_at')->nullable();
                $table->unsignedInteger('blocked_until')->nullable();
                $table->string('block_reason', 255)->nullable();
                $table->unsignedInteger('updated_at');
            });
        }

        // The reseller's console slug, kept with its token since the move to the console API.
        self::addColumn(self::TOKENS, 'slug', static function (Blueprint $table): void {
            $table->string('slug', 253)->nullable();
        });
        // Sign.net's own domain, learnt with the slug.
        self::addColumn(self::TOKENS, 'base_host', static function (Blueprint $table): void {
            $table->string('base_host', 253)->nullable();
        });
        // Where Sign.net takes files, learnt with the slug; null for the API's own address.
        self::addColumn(self::TOKENS, 'upload_url', static function (Blueprint $table): void {
            $table->string('upload_url', 270)->nullable();
        });
    }

    private static function installCache(): void
    {
        if (!Capsule::schema()->hasTable(self::CACHE)) {
            self::createTable(self::CACHE, static function (Blueprint $table): void {
                $table->string('cache_key', 191)->primary();
                $table->mediumText('payload');
                $table->unsignedInteger('expires_at');
            });
        }
    }

    private static function installUsage(): void
    {
        if (!Capsule::schema()->hasTable(self::USAGE)) {
            self::createTable(self::USAGE, static function (Blueprint $table): void {
                $table->string('tenant_id', 32)->primary();
                $table->text('reading');
                $table->text('extra');
            });
        }
    }

    /**
     * When the plugin learnt that a service's portal holds a suspension WHMCS did not make. A link
     * saved before then as suspended, while WHMCS does not show its service suspended, holds such a
     * suspension: WHMCS's own would have suspended the service too.
     */
    private static function addSuspendedOutsideAt(): void
    {
        if (self::hasColumn(self::SERVICES, 'suspended_outside_at')) {
            return;
        }
        self::addColumn(self::SERVICES, 'suspended_outside_at', static function (Blueprint $table): void {
            $table->unsignedInteger('suspended_outside_at')->nullable();
        });
        Capsule::table(self::SERVICES)
            ->where('state', ServiceLink::STATE_SUSPENDED)
            ->whereNull('suspended_outside_at')
            ->whereNotIn('service_id', static function (Builder $query): void {
                $query->select('id')->from('tblhosting')->where('domainstatus', 'Suspended');
            })
            ->update(['suspended_outside_at' => time()]);
    }

    /**
     * When the plugin learnt that a service's last portal was deleted. Version 1.1.0 left that portal's tenant id on
     * the link, and last saved the link when the portal was deleted, or later.
     */
    private static function addPortalDeletedAt(): void
    {
        if (self::hasColumn(self::SERVICES, 'portal_deleted_at')) {
            return;
        }
        self::addColumn(self::SERVICES, 'portal_deleted_at', static function (Blueprint $table): void {
            $table->unsignedInteger('portal_deleted_at')->nullable();
        });
        Capsule::table(self::SERVICES)
            ->whereNotNull('tenant_id')
            ->whereIn('state', [ServiceLink::STATE_TERMINATED, ServiceLink::STATE_PENDING])
            ->whereNull('portal_deleted_at')
            ->update(['portal_deleted_at' => Capsule::connection()->raw('updated_at')]);
    }

    /**
     * Records the WHMCS order of the service of each link that has none yet: a link an earlier version
     * saved. A link whose service is gone is given an order no service has, so that a newer service
     * WHMCS gives the same id never matches it.
     */
    private static function recordServiceOrders(): void
    {
        $unrecorded = static fn (): Builder => Capsule::table(self::SERVICES)->whereNull('order_id');
        if (!$unrecorded()->exists()) {
            return;
        }
        $orderOfService = sprintf(
            'COALESCE((SELECT COALESCE(orderid, 0) FROM tblhosting WHERE tblhosting.id = %s.service_id), %d)',
            self::SERVICES,
            ServiceLink::ORDER_OF_DELETED_SERVICE,
        );
        $unrecorded()->update(['order_id' => Capsule::connection()->raw($orderOfService)]);
    }

    /**
     * Creates a table that was missing. Two processes may both find it missing; the loser's error is
     * harmless once the table exists. An error after that leaves the table without its keys.
     *
     * @param \Closure(Blueprint): void $define
     */
    private static function createTable(string $table, \Closure $define): void
    {
        try {
            Capsule::schema()->create($table, $define);
        } catch (QueryException $exception) {
            if (!str_starts_with($exception->getSql(), 'create table') || !Capsule::schema()->hasTable($table)) {
                throw $exception;
            }
        }
    }

    /**
     * Adds a column to a table an earlier version created. The same two processes may find it missing.
     *
     * @param \Closure(Blueprint): void $define
     */
    private static function addColumn(string $table, string $column, \Closure $define): void
    {
        if (self::hasColumn($table, $column)) {
            return;
        }
        try {
            Capsule::schema()->table($table, $define);
        } catch (QueryException $exception) {
            if (!self::hasColumn($table, $column)) {
                throw $exception;
            }
        }
    }

    /**
     * @phpstan-impure Another process may add the column at any moment.
     */
    private static function hasColumn(string $table, string $column): bool
    {
        return Capsule::schema()->hasColumn($table, $column);
    }
}
