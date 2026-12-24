<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin;

use Illuminate\Database\Query\Builder;
use SignNet\Whmcs\Catalogue\KnownColumns;
use WHMCS\Database\Capsule;

/**
 * The product welcome email WHMCS sends once a portal exists. Its signnet_* merge fields are filled
 * by the EmailPreSend hook (Hooks\WelcomeEmailFields). Its text does not name Sign.net: the reseller's customers
 * may not know that name, and Sign.net's own email to the owner leaves it out too.
 */
final class EmailTemplateInstaller
{
    public const NAME = 'Sign.net Portal Welcome';

    private const TYPE = 'product';
    private const SUBJECT = 'Your portal has been set up';
    private const BODY = <<<'HTML'
        <p>Dear {$client_name},</p>
        <p>Your portal <strong>{$signnet_portal_name}</strong> has been set up at
        <a href="{$signnet_portal_url}">{$signnet_portal_url}</a>.</p>
        {if $signnet_domain_ready eq "no"}
        <p>The portal does not open yet. It opens once the DNS records for {$signnet_portal_host} are in place
        and have been confirmed.</p>
        {/if}
        {if $signnet_dns_records}
        <p>If you have not done so yet, create these DNS records for {$signnet_portal_host} with your DNS
        provider (type, name, value):</p>
        <pre>{$signnet_dns_records}</pre>
        {/if}
        <p>{$signnet_owner_email}, the portal's owner, is sent a separate email with a link to set a password: look
        for one from {$signnet_portal_name}. The link opens once the DNS records are in place, and works for
        24 hours after it was sent. If it has expired, or stops working, open the portal's sign-in page and
        ask for a new password there, or contact us.</p>
        <p>{$signature}</p>
        HTML;

    /**
     * Adds the template unless it exists, and answers its id.
     */
    public static function install(): int
    {
        $existing = self::findId();
        if ($existing !== null) {
            return $existing;
        }
        $now = date('Y-m-d H:i:s');

        return KnownColumns::insertGetId(
            'tblemailtemplates',
            [
                'type' => self::TYPE,
                'name' => self::NAME,
                'subject' => self::SUBJECT,
                'message' => self::BODY,
                'custom' => 1,
                'disabled' => 0,
                'plaintext' => 0,
            ],
            [
                'attachments' => '',
                'fromname' => '',
                'fromemail' => '',
                'language' => '',
                'copyto' => '',
                'blind_copy_to' => '',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    /**
     * The template's id in WHMCS's default language, or null when it is not installed.
     */
    public static function findId(): ?int
    {
        $id = Capsule::table('tblemailtemplates')
            ->where('type', self::TYPE)
            ->where('name', self::NAME)
            ->where(static function (Builder $query): void {
                // Translations are rows of the same name with a language set.
                $query->where('language', '')->orWhereNull('language');
            })
            ->orderBy('id')
            ->value('id');

        return $id === null ? null : (int) $id;
    }
}
