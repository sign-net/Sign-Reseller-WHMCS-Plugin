<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Customer;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Model\Branding;
use SignNet\ResellerApi\Model\PortalColor;
use SignNet\Whmcs\Branding\BrandingForm;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Module\PageFailureLog;
use SignNet\Whmcs\Patience;
use SignNet\Whmcs\Support\ErrorText;
use SignNet\Whmcs\Support\Notice;
use SignNet\Whmcs\Support\Settings;
use SignNet\Whmcs\Support\Texts;

/**
 * Where a customer changes their portal's colours and logos (templates/branding.tpl).
 */
final class BrandingPage implements CustomerPage
{
    private const PAGE = 'client area\'s Colours and logos page';

    private readonly Texts $texts;

    /**
     * @param array<string, mixed> $params WHMCS module parameters.
     */
    public function __construct(
        private readonly array $params,
        private readonly ServiceLink $link,
        private readonly int $clientId,
    ) {
        $this->texts = Texts::forCustomer();
    }

    public function render(?CustomerRequest $submitted): CustomerView
    {
        $notice = $submitted === null ? null : $this->submit($submitted);
        $notices = $notice === null ? [] : [$notice];
        try {
            $branding = ClientFactory::fromParams($this->params, Patience::Page)->getBranding($this->link->hostname);
        } catch (ApiException $exception) {
            PageFailureLog::note(self::PAGE, $this->params, ErrorText::describe($exception));

            $notices[] = Notice::notDone($this->texts->get('signnet_branding_load_failed'));

            return new CustomerView($notices, ['branding' => null]);
        }

        return new CustomerView($notices, ['branding' => $this->shown($branding)]);
    }

    private function submit(CustomerRequest $submitted): ?Notice
    {
        $client = ClientFactory::fromParams($this->params, Patience::Command, Settings::load()->logoUploadUrl());
        try {
            return (new BrandingForm($client, $this->link, $this->clientId, $this->texts))
                ->submit($submitted->form, $submitted->files);
        } catch (ApiException $exception) {
            return CustomerRefusal::notice($exception, $this->link, $this->clientId);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function shown(Branding $branding): array
    {
        $colors = [];
        foreach (BrandingForm::colors($this->texts) as $name => [$label, $hint]) {
            $colors[] = [
                'name' => $name,
                'label' => $label,
                'hint' => $hint,
                'value' => $branding->colors[$name] ?? '',
                'isRequired' => $name !== PortalColor::FOOTER,
            ];
        }

        // A replaced logo keeps its address, so the browser is made to fetch it again.
        return [
            'colors' => $colors,
            'colorPattern' => BrandingForm::COLOR_PATTERN,
            'topBar' => $branding->colors[PortalColor::TOP_BAR] ?? '',
            'logoUrl' => $branding->logoUrl . '?v=' . time(),
            'signInLogoUrl' => $branding->signInLogoUrl . '?v=' . time(),
        ];
    }
}
