<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Customer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Whmcs\Customer\CustomerAccess;
use WHMCS\User\Client;
use WHMCS\User\User;

final class CustomerAccessTest extends TestCase
{
    private const CLIENT_ID = 7;
    private const OWNER_ID = 70;

    protected function setUp(): void
    {
        WhmcsFake::reset();
        WhmcsFake::$client = new Client(self::CLIENT_ID, self::OWNER_ID);
        WhmcsFake::$user = new User(71);
    }

    #[Test]
    public function theOwnerOfTheAccountMayManageItsPortals(): void
    {
        WhmcsFake::$user = new User(self::OWNER_ID);

        self::assertTrue(CustomerAccess::mayManage(self::CLIENT_ID));
        self::assertSame([], WhmcsFake::$apiCalls);
    }

    #[Test]
    public function anAdministratorSignedInAsTheClientMayToo(): void
    {
        WhmcsFake::$user = null;
        WhmcsFake::$isMasqueradingAdmin = true;

        self::assertTrue(CustomerAccess::mayManage(self::CLIENT_ID));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool}>
     */
    public static function permissions(): iterable
    {
        yield 'listed' => [['result' => 'success', 'permissions' => ['products', 'manageproducts']], true];
        yield 'listed deeper' => [
            ['result' => 'success', 'permissions' => ['permission' => ['products', 'manageproducts']]],
            true,
        ];
        yield 'as text' => [['result' => 'success', 'permissions' => 'products,manageproducts'], true];
        yield 'only viewing products' => [['result' => 'success', 'permissions' => ['products']], false];
        yield 'none listed' => [['result' => 'success'], false];
        yield 'a failure' => [['result' => 'error', 'message' => 'manageproducts'], false];
    }

    /**
     * @param array<string, mixed> $answer
     */
    #[Test]
    #[DataProvider('permissions')]
    public function anotherUserNeedsThePermissionToManageProducts(array $answer, bool $may): void
    {
        WhmcsFake::$apiHandlers['GetUserPermissions'] = static fn (): array => $answer;

        self::assertSame($may, CustomerAccess::mayManage(self::CLIENT_ID));
        self::assertSame(
            [['command' => 'GetUserPermissions', 'values' => ['user_id' => 71, 'client_id' => self::CLIENT_ID]]],
            WhmcsFake::$apiCalls,
        );
    }

    #[Test]
    public function nobodyMayManageAnotherClientsPortal(): void
    {
        WhmcsFake::$user = new User(self::OWNER_ID);
        self::assertFalse(CustomerAccess::mayManage(8));

        WhmcsFake::$isMasqueradingAdmin = true;
        self::assertFalse(CustomerAccess::mayManage(8));

        WhmcsFake::$client = null;
        self::assertFalse(CustomerAccess::mayManage(self::CLIENT_ID));
    }
}
