<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Module;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;
use SignNet\Whmcs\Module\ClientAreaView;

/**
 * What the customer's Overview shows.
 */
final class ClientAreaViewTest extends TestCase
{
    #[Test]
    public function itListsOneCnamePerNameBecauseANameHoldsOnlyOne(): void
    {
        $label = PrivateLabel::fromArray(['domainSetup' => [
            'attached' => true,
            'verified' => false,
            'records' => [
                ['type' => 'CNAME', 'name' => 'sign.acme.test', 'value' => 'first.example.net'],
                ['type' => 'CNAME', 'name' => 'sign.acme.test', 'value' => 'second.example.net'],
                ['type' => 'TXT', 'name' => '_verify.acme.test', 'value' => 'token'],
                ['type' => 'TXT', 'name' => '_verify.acme.test', 'value' => 'other-token'],
            ],
            'note' => null,
        ]] + ApiFixtures::privateLabel());

        $records = ClientAreaView::variables(7, null, $label, false, 'Active')['dnsRecords'];

        self::assertSame([
            ['type' => 'CNAME', 'name' => 'sign.acme.test', 'value' => 'first.example.net'],
            ['type' => 'TXT', 'name' => '_verify.acme.test', 'value' => 'token'],
            ['type' => 'TXT', 'name' => '_verify.acme.test', 'value' => 'other-token'],
        ], $records);
    }
}
