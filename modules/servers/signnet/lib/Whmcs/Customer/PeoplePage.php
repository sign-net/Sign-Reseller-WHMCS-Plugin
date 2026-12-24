<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Customer;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Model\ItemCode;
use SignNet\ResellerApi\Model\NewPerson;
use SignNet\ResellerApi\Model\PortalUser;
use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Module\ClientAreaView;
use SignNet\Whmcs\Module\PageFailureLog;
use SignNet\Whmcs\Patience;
use SignNet\Whmcs\People\PastedPeople;
use SignNet\Whmcs\People\PeopleAnswer;
use SignNet\Whmcs\People\PeopleForm;
use SignNet\Whmcs\People\PortalPeople;
use SignNet\Whmcs\People\RoleName;
use SignNet\Whmcs\Provisioning\ProductSettings;
use SignNet\Whmcs\Support\ErrorText;
use SignNet\Whmcs\Support\Notice;
use SignNet\Whmcs\Support\Submitted;

/**
 * Where a customer sees who is on their portal, adds and removes people, and sends the set-password email again
 * (templates/people.tpl).
 */
final class PeoplePage implements CustomerPage
{
    private const LOAD_FAILED = 'We could not load the people on your portal right now. Please try again later.';

    /**
     * @param array<string, mixed> $params WHMCS module parameters.
     */
    public function __construct(
        private readonly array $params,
        private readonly ServiceLink $link,
        private readonly PrivateLabel $label,
        private readonly int $clientId,
    ) {
    }

    public function render(?CustomerRequest $submitted): CustomerView
    {
        $portal = new PortalPeople(
            ClientFactory::fromParams($this->params, Patience::Page),
            ClientFactory::fromParams($this->params),
            $this->label->tenantId,
            $this->label->primaryHost,
        );
        $form = $submitted->form ?? [];
        $answer = $submitted === null ? new PeopleAnswer() : $this->submit($portal, $form);
        $notices = $answer->notices;
        $people = null;
        // A list to confirm is shown without the people already there.
        if ($answer->toConfirm === []) {
            try {
                $people = $portal->all();
            } catch (ApiException $exception) {
                PageFailureLog::note('client area\'s People page', $this->params, ErrorText::describe($exception));
                $notices[] = Notice::notDone(self::LOAD_FAILED);
            }
        }

        return new CustomerView($notices, [
            'people' => $people === null ? null : array_map([self::class, 'row'], $people),
            'peopleCount' => count($people ?? []),
            'seats' => $this->seats(),
            'upgradeUrl' => ClientAreaView::upgradeUrl($this->link->serviceId),
            'hasSeatFree' => !$this->keepsWithinSeats() || count($people ?? []) < $this->seats(),
            'keepsWithinSeats' => $this->keepsWithinSeats(),
            'toConfirm' => array_map([self::class, 'listed'], $answer->toConfirm),
            'toConfirmCount' => count($answer->toConfirm),
            'listToConfirm' => PastedPeople::write($answer->toConfirm),
            'form' => self::fields($answer->keepsForm ? $form : []),
        ]);
    }

    /**
     * @param array<mixed> $form
     */
    private function submit(PortalPeople $portal, array $form): PeopleAnswer
    {
        $peopleForm = new PeopleForm(
            $portal,
            $this->link,
            $this->keepsWithinSeats() ? $this->seats() : null,
            false,
            $this->clientId,
        );
        try {
            return $peopleForm->submit($form);
        } catch (ApiException $exception) {
            return new PeopleAnswer(
                [CustomerRefusal::notice($exception, $this->link, $this->clientId)],
                keepsForm: true,
            );
        }
    }

    private function keepsWithinSeats(): bool
    {
        return ProductSettings::fromParams($this->params)->keepsPeopleWithinSeats();
    }

    /**
     * How many people the portal's package has seats for.
     */
    private function seats(): int
    {
        return $this->label->package->allocated[ItemCode::SEATS] ?? 0;
    }

    /**
     * @return array<string, string|bool>
     */
    private static function row(PortalUser $person): array
    {
        return [
            'id' => $person->userId,
            'name' => trim($person->firstName . ' ' . $person->lastName),
            'email' => $person->email,
            'role' => RoleName::of($person),
            'canRemove' => $person->canBeRemoved(),
        ];
    }

    /**
     * @return array{name: string, email: string}
     */
    private static function listed(NewPerson $person): array
    {
        return [
            'name' => $person->firstName . ' ' . $person->lastName,
            'email' => $person->email,
        ];
    }

    /**
     * @param array<mixed> $form
     *
     * @return array<string, string>
     */
    private static function fields(array $form): array
    {
        return [
            'firstName' => Submitted::text($form, 'first_name'),
            'lastName' => Submitted::text($form, 'last_name'),
            'email' => Submitted::text($form, 'email'),
            'list' => Submitted::text($form, 'list'),
        ];
    }
}
