<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Import\ImportForm;
use SignNet\Whmcs\Import\ProductOffer;
use SignNet\Whmcs\Import\WhmcsClient;
use SignNet\Whmcs\Support\Html;

/**
 * Asks how WHMCS is to bill the client for the portal.
 */
final class ImportFormView
{
    private const OTHER_OWNER = 'The portal\'s owner signs in as %s, which is neither this client\'s email address nor '
        . 'that of one of its users. Check that this is the right client: importing gives them control of the portal, '
        . 'and leaves its owner as it is.';
    private const NO_OFFER = 'No product that sells a package has a price in %s, this client\'s currency. Add one on '
        . 'the product\'s Pricing tab. If no product sells a package yet, create one on the Packages tab first. '
        . 'One-time products cannot be used here.';
    private const OFFER_HELP = 'The price is the product\'s, in the client\'s currency. Add-ons the portal holds are '
        . 'added at your prices, if the product sells them in that currency and billing cycle. To bill another amount, '
        . 'change Recurring Amount on the service afterwards. One-time products are not offered, nor are those without '
        . 'a price in the client\'s currency.';
    private const DATE_HELP = [
        'The day the client\'s next payment is due: tomorrow or later. Leave it empty for a free product.',
        'WHMCS invoices and emails them 14 days before it, unless you changed that under Automation Settings. For a '
            . 'nearer day, it does so on its next daily run.',
        'If you have already invoiced that payment, give the due date after it. If another service in WHMCS bills them '
            . 'for this portal, do not import it: link the portal to that service, or they are billed twice.',
    ];
    private const MAKE_OWNER = 'Make this client the portal\'s owner, as %s. Nobody is on the portal yet, and Sign.net '
        . 'emails them a link to set a password. Later, only they can hand the portal to someone else.';
    private const QUIET = 'WHMCS sends the client no invoice and no email for the import itself. It may tell your own '
        . 'staff about the new order.';

    /**
     * @param string $portalUrl Where the portal's client is chosen.
     */
    public function __construct(
        private readonly PrivateLabel $portal,
        private readonly WhmcsClient $client,
        private readonly string $portalUrl,
    ) {
    }

    /**
     * @param array<string, ProductOffer> $offers
     * @param array<string, string> $paymentMethods By system name.
     */
    public function render(array $offers, array $paymentMethods, ImportForm $form): string
    {
        $heading = sprintf('Import it for %s (#%d), %s', $this->client->name, $this->client->id, $this->client->email);

        return '<h3>' . Html::escape($heading) . '</h3>'
            . $this->otherOwner()
            . ($offers === []
                ? AdminHtml::alert('warning', sprintf(self::NO_OFFER, $this->client->currencyCode))
                : $this->form($offers, $paymentMethods, $form))
            . '<p>' . AdminHtml::link($this->portalUrl, 'Choose another client', 'btn btn-default') . '</p>';
    }

    private function otherOwner(): string
    {
        $owner = $this->portal->owner;

        return $owner === null || $this->client->hasAddress($owner->email)
            ? ''
            : AdminHtml::alert('warning', sprintf(self::OTHER_OWNER, $owner->email));
    }

    /**
     * @param array<string, ProductOffer> $offers
     * @param array<string, string> $paymentMethods
     */
    private function form(array $offers, array $paymentMethods, ImportForm $form): string
    {
        $labels = array_map(static fn (ProductOffer $offer): string => $offer->label(), $offers);

        return AdminHtml::form(
            $this->portalUrl . '&client=' . $this->client->id,
            AdminHtml::field(
                'Product and billing cycle',
                AdminHtml::select('offer', ['' => 'Choose one'] + $labels, $form->offer),
                self::OFFER_HELP,
            )
                . AdminHtml::field('Next due date', AdminHtml::input('next_due_date', $form->nextDueDate, [
                    'type' => 'date',
                    'min' => date('Y-m-d', strtotime('tomorrow')),
                ]) . AdminHtml::helpList(self::DATE_HELP))
                . AdminHtml::field(
                    'Payment method',
                    AdminHtml::select('payment_method', ['' => 'Choose one'] + $paymentMethods, $form->paymentMethod),
                )
                . ($this->portal->hasNobody()
                    ? AdminHtml::checkbox(
                        'make_owner',
                        $form->makesOwner,
                        sprintf(self::MAKE_OWNER, $this->client->email),
                    )
                    : '')
                . AdminHtml::submit('Import this portal')
                . '<p class="help-block">' . Html::escape(self::QUIET) . '</p>',
            ['onsubmit' => 'this.querySelector("button").disabled = true'],
        );
    }
}
