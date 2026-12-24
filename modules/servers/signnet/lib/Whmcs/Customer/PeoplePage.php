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
use SignNet\Whmcs\Support\Texts;

/**
 * Where a customer sees who is on their portal, adds and removes people, and sends the set-password email again
 * (templates/people.tpl).
 */
final class PeoplePage implements CustomerPage
{
    private readonly Texts $texts;

    /**
     * @param array<string, mixed> $params WHMCS module parameters.
     */
    public function __construct(
        private readonly array $params,
        private readonly ServiceLink $link,
        private readonly PrivateLabel $label,
        private readonly int $clientId,
    ) {
        $this->texts = Texts::forCustomer();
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
                $notices[] = Notice::notDone($this->texts->get('signnet_people_load_failed'));
            }
        }

        return new CustomerView($notices, [
            'people' => $people === null
                ? null
                : array_map(fn (PortalUser $person): array => $this->row($person), $people),
            'summary' => $this->summary(count($people ?? [])),
            'upgradeUrl' => ClientAreaView::upgradeUrl($this->link->serviceId),
            'hasSeatFree' => !$this->keepsWithinSeats() || count($people ?? []) < $this->seats(),
            'toConfirm' => array_map([self::class, 'listed'], $answer->toConfirm),
            'confirmTitle' => $this->texts->get(
                count($answer->toConfirm) === 1 ? 'signnet_people_confirm_one' : 'signnet_people_confirm_several',
                ['count' => count($answer->toConfirm)],
            ),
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
            $this->texts,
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
     * How many people there are, how many the package has seats for, and what more people cost.
     */
    private function summary(int $people): string
    {
        return implode(' ', [
            $this->texts->get('signnet_people_count', ['count' => $people]),
            ...($this->seats() > 0 ? [$this->texts->get('signnet_people_seats', ['count' => $this->seats()])] : []),
            ...($this->keepsWithinSeats() ? [] : [$this->texts->get('signnet_people_past_seats')]),
        ]);
    }

    /**
     * @return array<string, string|bool>
     */
    private function row(PortalUser $person): array
    {
        return [
            'id' => $person->userId,
            'name' => trim($person->firstName . ' ' . $person->lastName),
            'email' => $person->email,
            'role' => RoleName::of($person, $this->texts),
            'canRemove' => $person->canBeRemoved(),
            'removeQuestion' => $this->texts->get('signnet_people_remove_question', ['email' => $person->email]),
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
