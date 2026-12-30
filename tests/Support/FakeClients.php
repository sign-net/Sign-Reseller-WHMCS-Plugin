<?php

declare(strict_types=1);

namespace SignNet\Tests\Support;

use SignNet\Whmcs\Db\Rows;
use WHMCS\Database\Capsule;

/**
 * WHMCS's API for clients, as far as an import uses it: it reads the test database.
 */
final class FakeClients
{
    public static function install(): void
    {
        WhmcsFake::$apiHandlers += [
            'GetClients' => static fn (array $values): array => self::getClients($values),
            'GetClientsDetails' => static fn (array $values): array => self::getClientsDetails($values),
        ];
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private static function getClients(array $values): array
    {
        $search = $values['search'] . '%';
        $found = Rows::all(
            Capsule::table('tblclients')
                ->where('firstname', 'like', $search)
                ->orWhere('lastname', 'like', $search)
                ->orWhere('companyname', 'like', $search)
                ->orWhere('email', 'like', $search)
                ->orderBy('id'),
        );
        $listed = ['id' => 0, 'firstname' => 0, 'lastname' => 0, 'companyname' => 0, 'email' => 0, 'status' => 0];

        return ['result' => 'success', 'totalresults' => count($found), 'clients' => ['client' => array_map(
            static fn (array $row): array => array_intersect_key($row, $listed),
            array_slice($found, 0, $values['limitnum']),
        )]];
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private static function getClientsDetails(array $values): array
    {
        $client = Rows::first(Capsule::table('tblclients')->where('id', $values['clientid']));
        if ($client === null) {
            return ['result' => 'error', 'message' => 'Client Not Found'];
        }
        $code = Capsule::table('tblcurrencies')->where('id', $client['currency'])->value('code');

        return ['result' => 'success', 'client' => $client + [
            'currency_code' => $code,
            'users' => ['user' => [
                ['id' => 1, 'name' => 'Owner', 'email' => $client['email'], 'is_owner' => true],
                ['id' => 2, 'name' => 'Helper', 'email' => 'helper@acme.test', 'is_owner' => false],
            ]],
        ]];
    }
}
