<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\ResellerApi\Model\NewPerson;
use SignNet\ResellerApi\Model\PortalUser;
use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\People\PastedPeople;
use SignNet\Whmcs\People\PeopleForm;
use SignNet\Whmcs\People\RoleName;
use SignNet\Whmcs\Support\Html;
use SignNet\Whmcs\Support\Submitted;

final class PeopleView
{
    /**
     * @param string $url Where the forms are submitted.
     * @param array<mixed> $form What a form that has to be corrected held.
     */
    public function __construct(private readonly string $url, private readonly array $form)
    {
    }

    /**
     * @param list<PortalUser> $people
     * @param int|null $seats How many the portal's package has; null when that is not known yet.
     */
    public function people(array $people, ?int $seats): string
    {
        return '<p>' . Html::escape(sprintf(
            'People on this portal: %d.%s Everyone here takes a seat; people who only sign what they are sent do not.',
            count($people),
            $seats === null ? '' : sprintf(' Seats in its package: %d.', $seats),
        )) . '</p>'
            . Html::table(['Name', 'Email address', 'Role', ''], array_map([$this, 'row'], $people), 'table '
                . 'table-striped');
    }

    public function forms(): string
    {
        return '<h3>Add a person</h3>' . $this->addForm() . '<h3>Add several people</h3>' . $this->listForm();
    }

    /**
     * @param list<NewPerson> $people A checked list, which is added once the administrator agrees.
     */
    public function confirmation(array $people): string
    {
        return '<h3>' . Html::escape(
            count($people) === 1 ? 'Add this person?' : sprintf('Add these %d people?', count($people)),
        ) . '</h3><p>Whoever is new is sent an email with a link to set a password.</p>'
            . Html::table(['Name', 'Email address'], array_map(static fn (NewPerson $person): array => [
                Html::escape($person->firstName . ' ' . $person->lastName),
                Html::escape($person->email),
            ], $people), 'table table-striped')
            . $this->formDoing(
                PeopleForm::ADD_LIST,
                AdminHtml::hidden('list', PastedPeople::write($people))
                    . AdminHtml::submit('Add')
                    . ' ' . AdminHtml::link($this->url, 'Cancel', 'btn btn-default'),
            );
    }

    /**
     * @return list<string>
     */
    private function row(PortalUser $person): array
    {
        return [
            Html::escape(trim($person->firstName . ' ' . $person->lastName)),
            Html::escape($person->email),
            Html::escape(RoleName::of($person)),
            $this->button(PeopleForm::INVITE, $person, 'Email a set-password link', ' to ')
                . ($person->canBeRemoved() ? ' ' . $this->button(PeopleForm::REMOVE, $person, 'Remove', ' ', [
                    'data-confirm' => sprintf(
                        'Remove %s from this portal? They can no longer sign in. What they signed and sent stays.',
                        $person->email,
                    ),
                    'onsubmit' => 'return confirm(this.dataset.confirm)',
                ]) : ''),
        ];
    }

    /**
     * @param string $to What stands between the button's text and the person's address, for a screen reader.
     * @param array<string, string> $attributes The form's.
     */
    private function button(string $do, PortalUser $person, string $text, string $to, array $attributes = []): string
    {
        return $this->formDoing(
            $do,
            AdminHtml::hidden('user', $person->userId)
                . AdminHtml::submit($text, 'btn btn-default btn-sm', $text . $to . $person->email),
            ['style' => 'display:inline-block'] + $attributes,
        );
    }

    private function addForm(): string
    {
        return $this->formDoing(
            PeopleForm::ADD,
            AdminHtml::field('First name', $this->input('first_name', ['maxlength' => '50']))
                . AdminHtml::field('Last name', $this->input('last_name', ['maxlength' => '50']))
                . AdminHtml::field('Email address', $this->input('email', ['type' => 'email']))
                . AdminHtml::checkbox(
                    'is_admin',
                    Submitted::text($this->form, 'is_admin') !== '',
                    'Make them an administrator of the portal. This cannot be taken back from WHMCS.',
                )
                . AdminHtml::submit('Add')
                . '<p class="help-block">' . Html::escape('They are sent an email with a link to set a password. Past '
                    . 'the package\'s seats, each person counts against your own Sign.net allowance.') . '</p>',
        );
    }

    private function listForm(): string
    {
        return $this->formDoing(
            PeopleForm::CHECK_LIST,
            AdminHtml::field(
                'First name, last name, email address: one person on each line',
                AdminHtml::textarea('list', Submitted::text($this->form, 'list'), [
                    'rows' => '6',
                    'required' => true,
                    'placeholder' => 'Ada, Lovelace, ada@example.com',
                ]),
                'You can paste these three columns from a spreadsheet. You see the list again before anyone is added.',
            ) . AdminHtml::submit('Check the list', 'btn btn-default'),
        );
    }

    /**
     * @param array<string, string|bool> $attributes
     */
    private function input(string $name, array $attributes): string
    {
        return AdminHtml::input($name, Submitted::text($this->form, $name), ['required' => true] + $attributes);
    }

    /**
     * @param array<string, string|bool> $attributes
     */
    private function formDoing(string $do, string $html, array $attributes = []): string
    {
        return AdminHtml::form($this->url, AdminHtml::hidden('do', $do) . $html, $attributes);
    }
}
