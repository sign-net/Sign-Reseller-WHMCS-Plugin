<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\AdminRequest;
use SignNet\Whmcs\Import\ClientSearch;
use SignNet\Whmcs\Import\ImportException;
use SignNet\Whmcs\Import\WhmcsClient;
use SignNet\Whmcs\Support\Html;

/**
 * Where the administrator says whose portal it is. The portal's owner is looked for first, but nobody is chosen for
 * them: whoever is chosen gets control of the portal.
 */
final class ClientPicker
{
    private const WHAT_IT_GIVES = 'The client you choose controls this portal from WHMCS: as far as its product '
        . 'allows, they can manage its people, colours and logos, and ask to cancel it. Anyone can register in WHMCS '
        . 'under any name and email address, so make sure that they are who you think.';

    /**
     * @throws ImportException
     */
    public static function render(AdminRequest $request, int $serverId, PrivateLabel $portal): string
    {
        $url = ImportHeader::url($request, $serverId, $portal->tenantId);
        $search = $request->query('search');
        $text = $search === '' ? (string) $portal->owner?->email : $search;

        return '<h3>Whose portal is it?</h3><p>' . Html::escape(self::WHAT_IT_GIVES) . '</p>'
            . AdminHtml::searchForm($url, AdminHtml::field(
                'Find a client',
                AdminHtml::input('search', $text),
                'The start of their first name, last name, company name or email address.',
            ) . AdminHtml::submit('Search'))
            . ($text === '' ? '' : self::results($url, $text))
            . '<p>The owner may be someone who signs in for one of your clients, so search for the company too. Not a '
            . 'client yet? Add them in WHMCS first, then search again. '
            . AdminHtml::link('clientsadd.php', 'Add a client') . '</p>'
            . '<p>' . AdminHtml::link(
                $request->url(PortalsPage::PAGE, ['action' => PortalsPage::IMPORT]),
                'Choose another portal',
                'btn btn-default',
            ) . '</p>';
    }

    /**
     * @throws ImportException
     */
    private static function results(string $url, string $text): string
    {
        $found = ClientSearch::startingWith($text);
        if ($found['clients'] === []) {
            return '<p>' . Html::escape(sprintf('No client matches "%s".', $text)) . '</p>';
        }
        $rows = array_map(static fn (WhmcsClient $client): array => [
            Html::escape(sprintf('%s (#%d)', $client->name, $client->id)),
            Html::escape($client->email),
            Html::escape($client->status),
            $client->isClosed()
                ? 'WHMCS takes no orders for a closed client.'
                : AdminHtml::link($url . '&client=' . $client->id, 'Choose', 'btn btn-default btn-sm'),
        ], $found['clients']);

        return Html::table(['Client', 'Email address', 'Status', ''], $rows, 'table table-striped')
            . ($found['hasMore'] ? '<p>There are more clients than these. Type more to narrow it down.</p>' : '');
    }
}
