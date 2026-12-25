<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Import;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\Whmcs\Import\ImportForm;
use SignNet\Whmcs\Import\ProductOffer;
use SignNet\Whmcs\Import\WhmcsClient;

final class ImportFormTest extends TestCase
{
    #[Test]
    public function anEmptyFormSaysAllThatIsMissing(): void
    {
        self::assertSame(
            ['Choose a product and billing cycle.', 'Give a next due date after today.', 'Choose a payment method.'],
            $this->problems([]),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function datesRefused(): iterable
    {
        yield 'today' => [date('Y-m-d')];
        yield 'a day that does not exist' => ['2099-02-30'];
        yield 'another way of writing a date' => ['01/02/2099'];
    }

    #[Test]
    #[DataProvider('datesRefused')]
    public function theDueDateIsARealDayAfterToday(string $date): void
    {
        self::assertSame(['Give a next due date after today.'], $this->problems(['next_due_date' => $date] + [
            'offer' => '3:monthly',
            'payment_method' => 'stripe',
        ]));
    }

    #[Test]
    public function aCompleteFormBecomesAnOrder(): void
    {
        $tomorrow = date('Y-m-d', strtotime('tomorrow'));
        $form = ImportForm::fromPost([
            'offer' => '3:monthly',
            'next_due_date' => $tomorrow,
            'payment_method' => 'stripe',
            'make_owner' => '1',
        ]);
        self::assertSame([], $form->problems(self::offers(), ['stripe' => 'Card']));

        $order = $form->order(4, 'tenant', self::client(), self::offers());

        self::assertSame(
            [4, 'tenant', 3, $tomorrow, 'stripe', true],
            [
                $order->serverId,
                $order->tenantId,
                $order->offer->productId,
                $order->nextDueDate,
                $order->paymentMethod,
                $order->makesOwner,
            ],
        );
    }

    #[Test]
    public function aFreeProductIsNeverDue(): void
    {
        $free = ['offer' => '5:free', 'next_due_date' => '', 'payment_method' => 'stripe'];

        self::assertSame([], $this->problems($free));
        self::assertNull(ImportForm::fromPost($free)->order(4, 'tenant', self::client(), self::offers())->nextDueDate);
        self::assertSame(
            ['A free product is never due. Clear the next due date, or choose another product.'],
            $this->problems(['next_due_date' => '2099-01-01'] + $free),
            'Whoever types a date expects a bill.',
        );
    }

    /**
     * @param array<string, string> $post
     *
     * @return list<string>
     */
    private function problems(array $post): array
    {
        return ImportForm::fromPost($post)->problems(self::offers(), ['stripe' => 'Card']);
    }

    /**
     * @return array<string, ProductOffer>
     */
    private static function offers(): array
    {
        return [
            '3:monthly' => new ProductOffer(3, 'Team', 'monthly', '49.00 USD', false),
            '5:free' => new ProductOffer(5, 'Trial', 'free', '', false),
        ];
    }

    private static function client(): WhmcsClient
    {
        return new WhmcsClient(7, 'Acme', 'Ada', 'Lovelace', 'ada@acme.test', 'Active');
    }
}
