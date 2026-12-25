<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Import;

use SignNet\Whmcs\Support\Html;

/**
 * Finds WHMCS's clients.
 */
final class ClientSearch
{
    private const LIMIT = 25;

    /**
     * The clients whose first, last, full or company name or email address starts with the text. WHMCS looks for it in
     * the names as it keeps them, HTML-encoded, so a text that encoding changes is looked for in both forms.
     *
     * @return array{clients: list<WhmcsClient>, hasMore: bool}
     *
     * @throws ImportException
     */
    public static function startingWith(string $text): array
    {
        $clients = [];
        $hasMore = false;
        foreach (array_unique([$text, Html::escape($text)]) as $search) {
            $answer = WhmcsApi::call('GetClients', ['search' => $search, 'limitnum' => self::LIMIT]);
            foreach (WhmcsApi::rows($answer, 'clients', 'client') as $row) {
                $client = WhmcsClient::fromRow($row);
                $clients[$client->id] = $client;
            }
            $hasMore = $hasMore || (int) ($answer['totalresults'] ?? 0) > self::LIMIT;
        }

        return ['clients' => array_values($clients), 'hasMore' => $hasMore];
    }

    /**
     * @throws ImportException When WHMCS has no such client.
     */
    public static function byId(int $clientId): WhmcsClient
    {
        $answer = WhmcsApi::call('GetClientsDetails', ['clientid' => $clientId]);

        return WhmcsClient::fromRow(is_array($answer['client'] ?? null) ? $answer['client'] : []);
    }
}
