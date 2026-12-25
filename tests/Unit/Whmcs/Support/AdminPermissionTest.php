<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Support;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Whmcs\Support\AdminPermission;
use WHMCS\User\Admin;

final class AdminPermissionTest extends TestCase
{
    protected function tearDown(): void
    {
        WhmcsFake::reset();
        parent::tearDown();
    }

    #[Test]
    public function itAsksWhmcsWhatTheSignedInAdministratorsRoleAllows(): void
    {
        WhmcsFake::$admin = new Admin(['Add New Order']);

        self::assertTrue(AdminPermission::has('Add New Order'));
        self::assertFalse(AdminPermission::has('Delete Order'));
    }

    #[Test]
    public function nobodySignedInMayDoNothing(): void
    {
        self::assertFalse(AdminPermission::has('Add New Order'));
    }
}
