<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Import;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\Tests\Support\WhmcsFake;
use SignNet\Whmcs\Import\ImportException;
use SignNet\Whmcs\Import\WhmcsApi;

final class WhmcsApiTest extends TestCase
{
    protected function setUp(): void
    {
        WhmcsFake::reset();
    }

    #[Test]
    public function aRefusalGivesWhmcssReasonOrSaysThatItGaveNone(): void
    {
        $reasons = [];
        foreach ([['message' => ' Client ID Not Found '], []] as $answer) {
            WhmcsFake::$apiHandlers['AddOrder'] = static fn (): array => ['result' => 'error'] + $answer;
            try {
                WhmcsApi::call('AddOrder');
            } catch (ImportException $refusal) {
                $reasons[] = $refusal->getMessage();
            }
        }

        self::assertSame(['Client ID Not Found', 'WHMCS gave no reason.'], $reasons);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function answersWithoutRows(): iterable
    {
        yield 'no list' => [[]];
        yield 'an empty text for the list' => [['clients' => '']];
        yield 'an empty text for the rows' => [['clients' => ['client' => '']]];
        yield 'an empty text for the one row' => [['clients' => ['client' => ['']]]];
    }

    /**
     * @param array<string, mixed> $answer
     */
    #[Test]
    #[DataProvider('answersWithoutRows')]
    public function anAnswerWithoutRowsHasNone(array $answer): void
    {
        self::assertSame([], WhmcsApi::rows($answer, 'clients', 'client'));
    }
}
