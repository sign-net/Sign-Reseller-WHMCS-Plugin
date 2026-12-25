<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SignNet\Tests\Support\SignNetResponses;
use SignNet\Tests\Support\WhmcsSchema;
use SignNet\Whmcs\Admin\AdminRouter;
use WHMCS\Database\Capsule;

final class AdminRouterTest extends AdminPageTestCase
{
    #[Test]
    public function itAsksForASignNetServerFirst(): void
    {
        Capsule::table('tblservers')->delete();

        $html = $this->get(['page' => 'packages']);

        self::assertStringContainsString('<div class="alert alert-warning">Add a Sign.net server first', $html);
        self::assertSame([], $this->calls());
    }

    #[Test]
    public function itMarksTheCurrentTab(): void
    {
        $this->queueToken();
        $this->transport->queueData(['addons' => []]);

        $html = $this->get(['page' => 'addons']);

        self::assertStringContainsString(
            '<li class="active"><a href="addonmodules.php?module=signnet_reseller&amp;page=addons">Add-ons</a></li>',
            $html,
        );
        self::assertStringContainsString(
            '<li><a href="addonmodules.php?module=signnet_reseller&amp;page=dashboard">',
            $html,
        );
    }

    #[Test]
    public function itUsesTheDefaultServerSettingWhileThatServerIsActive(): void
    {
        $otherId = WhmcsSchema::insertServer(self::API_KEY, 'api.other.test');
        WhmcsSchema::setAddonSettings(['default_server' => (string) $otherId]);
        $this->queueToken();
        $this->transport->queueData(SignNetResponses::packageList());

        $this->get(['page' => 'packages']);

        self::assertSame(
            'https://api.other.test' . SignNetResponses::API . '/billing/packages/search',
            $this->transport->lastRequest()->url,
        );
    }

    #[Test]
    public function itSaysWhichOfSeveralServersThePagesShow(): void
    {
        $this->queueToken();
        $this->transport->queueData(SignNetResponses::packageList());
        $this->transport->queueData(SignNetResponses::packageList());
        self::assertStringNotContainsString('These pages show', $this->get(['page' => 'packages']));

        $otherId = WhmcsSchema::insertServer(self::API_KEY);
        Capsule::table('tblservers')->where('id', $otherId)->update(['name' => 'EU & UK']);
        WhmcsSchema::setAddonSettings(['default_server' => (string) $otherId]);

        self::assertStringContainsString(
            'These pages show the Sign.net account of the server &quot;EU &amp; UK&quot;, chosen under System Settings '
                . '&gt; Addon Modules. Only the lists of portals, and the pages about one portal, cover all your '
                . 'servers.',
            $this->get(['page' => 'packages']),
        );
    }

    #[Test]
    public function itFallsBackToTheFirstServerWhenTheDefaultIsDisabled(): void
    {
        $otherId = WhmcsSchema::insertServer(self::API_KEY, 'api.other.test');
        Capsule::table('tblservers')->where('id', $otherId)->update(['disabled' => 1]);
        WhmcsSchema::setAddonSettings(['default_server' => (string) $otherId]);
        $this->queueToken();
        $this->transport->queueData(SignNetResponses::packageList());

        $this->get(['page' => 'packages']);

        self::assertSame(
            'https://api.sign.test' . SignNetResponses::API . '/billing/packages/search',
            $this->transport->lastRequest()->url,
        );
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>}>
     */
    public static function actionsOnlyAPostedFormMayRun(): iterable
    {
        foreach (['archive', 'activate'] as $action) {
            yield "$action a package" => ['packages', $action, SignNetResponses::packageList()];
            yield "$action an add-on" => ['addons', $action, SignNetResponses::addonList()];
        }
    }

    /**
     * WHMCS's token is checked on posted forms only, so nothing a link opens may change anything.
     *
     * @param array<string, mixed> $list
     */
    #[Test]
    #[DataProvider('actionsOnlyAPostedFormMayRun')]
    public function aLinkOnlyShowsTheList(string $page, string $action, array $list): void
    {
        $this->queueToken();
        $this->transport->queueData($list);

        $this->get(['page' => $page, 'action' => $action, 'id' => 'some-id']);

        self::assertSame(
            [...self::FIRST_CALLS, 'POST ' . SignNetResponses::API . "/billing/$page/search"],
            $this->calls(),
        );
    }

    #[Test]
    public function itShowsAFailureOnThePageRatherThanLettingItReachWhmcs(): void
    {
        Capsule::schema()->drop('tblcurrencies');

        $html = (new AdminRouter())->render([], ['page' => 'packages', 'action' => 'create'], [], 'GET');

        self::assertStringContainsString('<ul class="nav nav-tabs"', $html);
        self::assertStringContainsString('<div class="alert alert-danger">', $html);
        self::assertStringContainsString('tblcurrencies', $html);
    }
}
