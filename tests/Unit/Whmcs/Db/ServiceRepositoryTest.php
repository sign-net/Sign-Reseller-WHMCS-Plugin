<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Db;

use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\DatabaseTestCase;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;

final class ServiceRepositoryTest extends DatabaseTestCase
{
    #[Test]
    public function takingAPortalOverFreesItsAddressOnlyOfServicesItWasUnlinkedFrom(): void
    {
        $links = new ServiceRepository();
        $links->save(new ServiceLink(202, 1, hostname: 'sign.acme.test', state: ServiceLink::STATE_UNLINKED));
        $links->save(new ServiceLink(203, 1, hostname: 'sign.other.test', state: ServiceLink::STATE_UNLINKED));
        $links->save(new ServiceLink(204, 1, hostname: 'sign.acme.test', state: ServiceLink::STATE_PENDING));

        $links->takeOver(
            new ServiceLink(101, 1, 'tenant-1', 'sign.acme.test', state: ServiceLink::STATE_ACTIVE),
            null,
        );

        self::assertSame(
            [101 => 'sign.acme.test', 202 => '', 203 => 'sign.other.test', 204 => 'sign.acme.test'],
            array_column(array_map(get_object_vars(...), $links->all()), 'hostname', 'serviceId'),
        );
    }
}
