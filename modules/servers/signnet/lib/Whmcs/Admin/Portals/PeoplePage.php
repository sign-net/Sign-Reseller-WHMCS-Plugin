<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\Whmcs\Admin\AdminRequest;
use SignNet\Whmcs\Admin\Page;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Patience;
use SignNet\Whmcs\People\PeopleAnswer;
use SignNet\Whmcs\People\PeopleForm;
use SignNet\Whmcs\People\PortalPeople;
use SignNet\Whmcs\Provisioning\DomainState;
use SignNet\Whmcs\Support\ErrorText;
use SignNet\Whmcs\Support\Notice;

/**
 * Where an administrator sees who is on a portal, adds and removes people, and sends the set-password email again.
 */
final class PeoplePage implements Page
{
    private const NOT_REACHABLE = 'The portal\'s address did not work when it was last checked. Until it does, the '
        . 'link in the email a new person gets does not open.';
    private const SUSPENDED = 'The service is suspended, so nobody can sign in to the portal until you unsuspend it.';

    public function __construct(private readonly ListedPortal $portal)
    {
    }

    public function render(AdminRequest $request): string
    {
        $people = new PortalPeople(
            ClientFactory::fromServerId($this->portal->serverId, Patience::Page),
            ClientFactory::fromServerId($this->portal->serverId),
            (string) $this->portal->link->tenantId,
            $this->portal->link->hostname,
        );
        $answer = $request->isPost() ? $this->submit($people, $request) : new PeopleAnswer();
        $view = new PeopleView(
            PortalHeader::url($request, $this->portal, PortalsPage::PEOPLE),
            $answer->keepsForm ? $request->form() : [],
        );
        if ($answer->toConfirm !== []) {
            return NoticeList::render($answer->notices) . $view->confirmation($answer->toConfirm);
        }
        try {
            $list = $view->people($people->all(), $this->portal->seats());
        } catch (ApiException $exception) {
            $list = NoticeList::render([Notice::notDone(ErrorText::describe($exception))]);
        }

        return NoticeList::render([...$answer->notices, ...$this->warnings()]) . $list . $view->forms();
    }

    /**
     * @return list<Notice> Why somebody added now could not use the portal yet.
     */
    private function warnings(): array
    {
        return [
            ...(DomainState::isReady($this->portal->link->domainSetup) ? [] : [Notice::partly(self::NOT_REACHABLE)]),
            ...($this->portal->whmcsStatus === 'Suspended' ? [Notice::partly(self::SUSPENDED)] : []),
        ];
    }

    private function submit(PortalPeople $people, AdminRequest $request): PeopleAnswer
    {
        $form = new PeopleForm($people, $this->portal->link, null, true, $this->portal->clientId);
        try {
            return $form->submit($request->form());
        } catch (ApiException $exception) {
            return new PeopleAnswer([Notice::notDone(ErrorText::describe($exception))], keepsForm: true);
        }
    }
}
