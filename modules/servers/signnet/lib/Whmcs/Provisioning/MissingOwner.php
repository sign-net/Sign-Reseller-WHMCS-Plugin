<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\ResellerApi\ResellerClient;
use SignNet\Whmcs\Support\ErrorText;

/**
 * Makes the client the owner of a portal that has none, which is how a provisioning call that broke off half way
 * leaves it: nobody can sign in to such a portal. Its first administrator is its owner.
 */
final class MissingOwner
{
    /** What to tell an administrator whose service is linked to a portal without an owner. */
    public const ADVICE = 'If the portal has no users at all, click "Unlink (keeps the portal)", then "Link '
        . 'existing portal", which makes the client its owner. Otherwise ask Sign.net to make one of its users an '
        . 'administrator.';

    public function __construct(private readonly ResellerClient $client)
    {
    }

    /**
     * @param array<string, mixed> $params WHMCS module parameters.
     *
     * @return string The owner's email address.
     *
     * @throws InvalidOrderException When the client has no name or no email address to give.
     * @throws PlanException When Sign.net did not confirm that it added them.
     */
    public function add(PrivateLabel $portal, array $params): string
    {
        ['email' => $email, 'firstName' => $firstName, 'lastName' => $lastName] = OrderDetails::ownerFrom($params);
        try {
            $added = $this->client->addUser($portal->tenantId, $email, $firstName, $lastName, true);
        } catch (ApiException $exception) {
            throw new PlanException(sprintf(
                'The portal %s has no owner, and making the client its owner (%s) failed, so this service was not '
                . 'linked to it. Try again. If that keeps failing, ask Sign.net to add an administrator to the '
                . 'portal, then click "Link existing portal". Details: %s',
                $portal->primaryHost,
                $email,
                ErrorText::describe($exception),
            ), 0, $exception);
        }
        logActivity(sprintf(
            'Sign.net: the portal %s had no owner, so the client was made its owner (%s). %s',
            $portal->primaryHost,
            $email,
            $added->emailed === false
                ? 'Sign.net sent them no email: click "Resend owner invite" if they have no password yet.'
                : 'Sign.net emails them a link to set their password.',
        ), (int) ($params['userid'] ?? 0));

        return $email;
    }
}
