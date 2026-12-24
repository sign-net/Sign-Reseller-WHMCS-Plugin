<?php

declare(strict_types=1);

namespace SignNet\Tests\Support;

use PHPUnit\Framework\TestCase;
use SignNet\ResellerApi\Auth\AccessToken;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\Db\DbTokenStore;
use SignNet\Whmcs\Db\Schema;
use WHMCS\Database\Capsule;

/**
 * A fresh in-memory WHMCS database for every test: WHMCS's own tables the plugin touches, plus
 * the plugin's.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        WhmcsFake::reset();
        $capsule = new Capsule();
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $capsule->setAsGlobal();
        WhmcsSchema::create();
        Schema::install();
    }

    /**
     * As though a token's console had been looked up, which names Sign.net's own domain: sign.test.
     */
    protected static function learnSignNetsOwnDomain(): void
    {
        (new DbTokenStore())->put(
            'another-key',
            new AccessToken('tok', [], 2_000_000_000, ApiFixtures::SLUG, ApiFixtures::BASE_HOST),
        );
    }
}
