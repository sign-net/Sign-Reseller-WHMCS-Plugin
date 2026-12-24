<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\ErrorCode;
use SignNet\ResellerApi\Model\SupportContact;
use SignNet\Whmcs\Admin\AdminHtml;
use SignNet\Whmcs\Admin\AdminRequest;
use SignNet\Whmcs\Admin\Page;
use SignNet\Whmcs\Admin\SignNetServer;
use SignNet\Whmcs\Support\ErrorText;
use SignNet\Whmcs\Support\Html;
use SignNet\Whmcs\Support\Notice;

/**
 * Where the reseller says whom new portals' owners ask for help: Sign.net keeps one contact for each reseller
 * account, and gives it in the email that welcomes an owner.
 */
final class SupportContactPage implements Page
{
    private const HELP = 'The email that welcomes a new portal\'s owner says to ask for help here. It is one contact '
        . 'for all portals on the Sign.net server this addon uses, and changing it leaves the emails already sent as '
        . 'they are.';

    public function __construct(private readonly SignNetServer $server)
    {
    }

    /**
     * @throws ApiException
     */
    public function render(AdminRequest $request): string
    {
        if (!$request->isPost()) {
            return self::form($request, $this->server->pageClient()->getSupportContact());
        }
        $contact = new SupportContact($request->post('email'), $request->post('url'));
        if ((string) $contact->url !== '' && stripos((string) $contact->url, 'https://') !== 0) {
            $notice = Notice::notDone('The web page must start with https://, so nothing was saved.');

            return NoticeList::render([$notice]) . self::form($request, $contact);
        }
        try {
            $contact = $this->server->client()->updateSupportContact($contact);
            logActivity('Sign.net: where new portal owners ask for help was changed.');
            $notice = Notice::done((string) $contact->email . $contact->url === ''
                ? 'Saved. New owners are given no contact from now on.'
                : 'Saved. New owners are told of it from now on.');
        } catch (ApiException $exception) {
            $notice = Notice::notDone($exception->errorCode === ErrorCode::INVALID_URL
                ? 'Sign.net refused the web page. Enter an address such as https://help.example.com, with no user name '
                    . 'or password in it.'
                : ErrorText::describe($exception));
        }

        return NoticeList::render([$notice]) . self::form($request, $contact);
    }

    private static function form(AdminRequest $request, SupportContact $contact): string
    {
        return '<h2>Where new owners ask for help</h2><p>' . Html::escape(self::HELP) . '</p>' . AdminHtml::form(
            $request->url(PortalsPage::PAGE, ['action' => PortalsPage::SUPPORT]),
            AdminHtml::field('Email address', AdminHtml::input('email', (string) $contact->email, [
                'type' => 'email',
                'maxlength' => '254',
            ]))
                . AdminHtml::field('Web page', AdminHtml::input('url', (string) $contact->url, [
                    'type' => 'url',
                    'maxlength' => '500',
                    'placeholder' => 'https://help.example.com',
                ]), 'Leave either one empty for none.')
                . AdminHtml::submit('Save')
                . ' ' . AdminHtml::link($request->url(PortalsPage::PAGE), 'Back to the portals', 'btn btn-default'),
        );
    }
}
