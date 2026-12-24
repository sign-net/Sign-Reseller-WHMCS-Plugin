<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Customer;

use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\Whmcs\Db\Cache;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\WhmcsServices;
use SignNet\Whmcs\Provisioning\DomainState;
use SignNet\Whmcs\Provisioning\ProductSettings;
use SignNet\Whmcs\Support\Notice;
use SignNet\Whmcs\Support\Texts;

/**
 * The pages a customer manages their portal on: which of them the service offers whoever is signed in, and the one
 * they asked for.
 */
final class CustomerArea
{
    public const PEOPLE = 'people';
    public const BRANDING = 'branding';

    private const TITLES = [
        self::PEOPLE => 'signnet_people_title',
        self::BRANDING => 'signnet_branding_title',
    ];

    /** So that one customer cannot use up the calls to Sign.net that every order shares. */
    private const CHANGES_A_MINUTE = 10;

    /**
     * @param array<string, mixed> $params WHMCS module parameters.
     * @param bool $isLive Whether the portal's address works. Until it does, nobody is added: the link in the email
     *     they get would not open.
     */
    public function __construct(
        private readonly array $params,
        private readonly ServiceLink $link,
        private readonly PrivateLabel $label,
        private readonly bool $isLive,
    ) {
    }

    /**
     * @param array<string, mixed> $params WHMCS module parameters.
     * @param string|null $whmcsStatus WHMCS's status for the service.
     *
     * @return self|null Null when the service has no portal its customer can use now.
     */
    public static function of(array $params, ?ServiceLink $link, ?PrivateLabel $label, ?string $whmcsStatus): ?self
    {
        if ($link === null || $label === null || $label->isSuspended()) {
            return null;
        }

        return in_array($whmcsStatus, WhmcsServices::USED_STATUSES, true) ? new self(
            $params,
            $link,
            $label,
            DomainState::isReady(DomainState::furthest($link->domainSetup, $label->domainSetup)),
        ) : null;
    }

    /**
     * @return array<string, string> Page => its address, for each the service offers whoever is signed in.
     */
    public function links(): array
    {
        $links = [];
        foreach ($this->offered() as $page) {
            $links[$page] = CustomerRequest::url($this->link->serviceId, $page);
        }

        return $links;
    }

    /**
     * @return list<string>
     */
    public function offered(): array
    {
        $settings = ProductSettings::fromParams($this->params);
        $pages = [
            ...($this->isLive && $settings->letsCustomersManagePeople() ? [self::PEOPLE] : []),
            ...($settings->letsCustomersChangeBranding() ? [self::BRANDING] : []),
        ];

        return $pages !== [] && CustomerAccess::mayManage($this->clientId()) ? $pages : [];
    }

    /**
     * @return array<string, mixed>|null What WHMCS shows in place of the Overview; null when that is what to show.
     */
    public function page(CustomerRequest $request): ?array
    {
        $page = $request->page();
        if ($page === '' || !in_array($page, $this->offered(), true)) {
            return null;
        }
        $refusal = $request->isPost() ? $this->refusal($request) : null;
        $view = $this->open($page)->render($request->isPost() && $refusal === null ? $request : null);
        $texts = Texts::forCustomer();

        return [
            'tabOverviewReplacementTemplate' => 'templates/' . $page . '.tpl',
            'templateVariables' => ['signnet' => [
                'text' => $texts->all(),
                'title' => $texts->get(self::TITLES[$page], ['portal' => $this->link->portalName]),
                'notices' => array_map(
                    static fn (Notice $notice): array => ['level' => $notice->level, 'lines' => $notice->lines],
                    $refusal === null ? $view->notices : [$refusal],
                ),
                'pageUrl' => CustomerRequest::url($this->link->serviceId, $page),
                'overviewUrl' => CustomerRequest::url($this->link->serviceId),
                'csrfToken' => generate_token('plain'),
            ] + $view->variables],
        ];
    }

    private function open(string $page): CustomerPage
    {
        return $page === self::PEOPLE
            ? new PeoplePage($this->params, $this->link, $this->label, $this->clientId())
            : new BrandingPage($this->params, $this->link, $this->clientId());
    }

    private function refusal(CustomerRequest $request): ?Notice
    {
        $reason = match (true) {
            $request->wasTooLarge() => 'signnet_change_too_large',
            !$request->isFromThisSession() => 'signnet_change_page_too_old',
            !$this->mayChangeNow() => 'signnet_change_too_often',
            default => null,
        };

        return $reason === null ? null : Notice::notDone(Texts::forCustomer()->get($reason));
    }

    private function mayChangeNow(): bool
    {
        for ($change = 1; $change <= self::CHANGES_A_MINUTE; $change++) {
            if (Cache::claim(sprintf('customer-change:%d:%d', $this->clientId(), $change), 60)) {
                return true;
            }
        }

        return false;
    }

    private function clientId(): int
    {
        return (int) ($this->params['userid'] ?? 0);
    }
}
