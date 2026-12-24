<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Customer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\ResellerApi\Exception\ErrorCode;
use SignNet\ResellerApi\Exception\ValidationException;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Whmcs\Customer\CustomerRefusal;
use SignNet\Whmcs\Db\ServiceLink;

final class CustomerRefusalTest extends TestCase
{
    /**
     * @return iterable<string, array{string, non-empty-string}>
     */
    public static function refusalsACustomerCanPutRight(): iterable
    {
        yield 'no seat is free' => [ErrorCode::SEAT_QUOTA_REACHED, 'The package has no seats free'];
        yield 'the person has gone' => [ErrorCode::USER_NOT_FOUND, 'That person is not on the portal any more.'];
        yield 'an administrator' => [ErrorCode::CANNOT_REMOVE_OWNER, 'The portal\'s administrators cannot be removed'];
        yield 'an email just sent' => [ErrorCode::TOO_FREQUENT, 'They were sent that email recently.'];
        yield 'an image it cannot read' => [ErrorCode::INVALID_IMAGE, 'That image could not be read'];
    }

    /**
     * @param non-empty-string $explanation
     */
    #[Test]
    #[DataProvider('refusalsACustomerCanPutRight')]
    public function itExplainsWhatACustomerCanPutRight(string $code, string $explanation): void
    {
        WhmcsFake::reset();

        $notice = CustomerRefusal::notice(new ValidationException('x', 400, $code), new ServiceLink(7, 1), 42);

        self::assertStringStartsWith($explanation, $notice->lines[0]);
        self::assertSame([], WhmcsFake::$activity);
    }
}
