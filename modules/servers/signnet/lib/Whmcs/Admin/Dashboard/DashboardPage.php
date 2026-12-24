<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Dashboard;

use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\AdminRequest;
use SignNet\Whmcs\Admin\Page;
use SignNet\Whmcs\Admin\SignNetServer;
use SignNet\Whmcs\Admin\SignNetServers;
use SignNet\Whmcs\Support\ErrorText;
use SignNet\Whmcs\Support\Settings;

/**
 * The reseller's plan and allowance, its API key, and what needs attention. Each part reports its
 * own failure, so what WHMCS knows still shows when Sign.net cannot be reached.
 */
final class DashboardPage implements Page
{
    public function __construct(
        private readonly SignNetServer $server,
        private readonly Settings $settings,
    ) {
    }

    public function render(AdminRequest $request): string
    {
        $account = '<h2>Plan and allowance</h2>' . $this->allowance()
            . '<h2>Points and credit</h2>' . $this->points()
            . '<h2>Portals that may need more</h2>' . $this->upsell()
            . '<h2>API key</h2>' . $this->apiKey();

        return '<h2>Needs attention</h2>' . $this->attention() . $account;
    }

    private function allowance(): string
    {
        try {
            $quota = $this->server->pageClient()->getQuota();
        } catch (\Exception $error) {
            return AdminHtml::alert('danger', ErrorText::describe($error));
        }

        return QuotaView::render($quota, $this->settings->lowAllowancePercent());
    }

    private function points(): string
    {
        try {
            $points = $this->server->pageClient()->getPoints();
        } catch (\Exception $error) {
            return AdminHtml::alert('danger', ErrorText::describe($error));
        }

        return PointsView::render($points->reseller) . LapsingCreditView::render($points, time());
    }

    private function upsell(): string
    {
        try {
            $list = new UpsellList();

            return UpsellView::render($list->build(), $list->notRead());
        } catch (\Exception $error) {
            return AdminHtml::alert('danger', ErrorText::describe($error));
        }
    }

    private function apiKey(): string
    {
        try {
            $environment = $this->server->keyEnvironment();
        } catch (\InvalidArgumentException $error) {
            return AdminHtml::alert('danger', ErrorText::describe($error));
        }
        try {
            $scopes = $this->server->pageClient()->grantedScopes();
        } catch (\Exception $error) {
            return ApiKeyView::render($environment, null) . AdminHtml::alert('danger', ErrorText::describe($error));
        }

        return ApiKeyView::render($environment, $scopes);
    }

    /**
     * The services of every Sign.net server are listed, so each server's portals are read, not only
     * those of the server the pages use.
     */
    private function attention(): string
    {
        $failures = '';
        $labels = [];
        foreach (SignNetServers::active() as $serverId => $name) {
            $server = $serverId === $this->server->serverId ? $this->server : new SignNetServer($serverId);
            try {
                $labels[$serverId] = $server->pageClient()->listPrivateLabels();
            } catch (\Exception $error) {
                $failures .= AdminHtml::alert('danger', sprintf(
                    'Portals on the server %s were not compared with Sign.net: %s',
                    $name,
                    ErrorText::describe($error),
                ));
            }
        }
        $items = (new AttentionList())->build($labels, $this->settings->invalidSettings());

        return $failures . AttentionView::render($items, $failures === '');
    }
}
