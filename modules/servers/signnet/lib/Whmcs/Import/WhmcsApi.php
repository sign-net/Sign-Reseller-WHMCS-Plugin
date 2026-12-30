<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Import;

/**
 * WHMCS's own API, called from inside WHMCS.
 */
final class WhmcsApi
{
    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed> Its answer.
     *
     * @throws ImportException With WHMCS's reason, when it refuses.
     */
    public static function call(string $command, array $values = []): array
    {
        $answer = localAPI($command, $values);
        if (($answer['result'] ?? '') !== 'success') {
            $reason = is_string($answer['message'] ?? null) ? trim($answer['message']) : '';
            throw new ImportException($reason === '' ? 'WHMCS gave no reason.' : $reason);
        }

        return $answer;
    }

    /**
     * The rows of a list in an answer, which WHMCS keeps one level down: "clients" holds "client", for instance.
     *
     * @param array<string, mixed> $answer
     *
     * @return list<array<string, mixed>> Empty when the answer has no such list.
     */
    public static function rows(array $answer, string $list, string $row): array
    {
        $rows = is_array($answer[$list] ?? null) ? ($answer[$list][$row] ?? null) : null;

        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }
}
