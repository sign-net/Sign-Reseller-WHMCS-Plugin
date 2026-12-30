<?php

declare(strict_types=1);

namespace SignNet\ResellerApi;

use SignNet\ResellerApi\Auth\TokenProvider;
use SignNet\ResellerApi\Auth\TokenStore;
use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\PrivateLabelGoneException;
use SignNet\ResellerApi\Http\Transport;
use SignNet\ResellerApi\Internal\Assert;
use SignNet\ResellerApi\Internal\AuthorizedSender;
use SignNet\ResellerApi\Internal\ConsoleSender;
use SignNet\ResellerApi\Internal\ConsoleSlug;
use SignNet\ResellerApi\Internal\ErrorMapper;
use SignNet\ResellerApi\Internal\Exchange;
use SignNet\ResellerApi\Internal\MultipartForm;
use SignNet\ResellerApi\Internal\Payload;
use SignNet\ResellerApi\Internal\RequestFactory;
use SignNet\ResellerApi\Internal\RequestSender;
use SignNet\ResellerApi\Model\AddUserResult;
use SignNet\ResellerApi\Model\AddedPeople;
use SignNet\ResellerApi\Model\Addon;
use SignNet\ResellerApi\Model\AddonInput;
use SignNet\ResellerApi\Model\AddonSummary;
use SignNet\ResellerApi\Model\AddonUpdate;
use SignNet\ResellerApi\Model\AllocationOutcome;
use SignNet\ResellerApi\Model\Assignment;
use SignNet\ResellerApi\Model\Branding;
use SignNet\ResellerApi\Model\DomainSetup;
use SignNet\ResellerApi\Model\LogoImage;
use SignNet\ResellerApi\Model\NewPerson;
use SignNet\ResellerApi\Model\Package;
use SignNet\ResellerApi\Model\PackageInput;
use SignNet\ResellerApi\Model\PackageSummary;
use SignNet\ResellerApi\Model\PackageUpdate;
use SignNet\ResellerApi\Model\Points;
use SignNet\ResellerApi\Model\PortalColor;
use SignNet\ResellerApi\Model\PortalUser;
use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\ResellerApi\Model\PrivateLabelSummary;
use SignNet\ResellerApi\Model\ProvisionRequest;
use SignNet\ResellerApi\Model\ProvisionResult;
use SignNet\ResellerApi\Model\Quota;
use SignNet\ResellerApi\Model\SupportContact;
use SignNet\ResellerApi\Model\SuspensionState;
use SignNet\ResellerApi\Model\Usage;
use SignNet\ResellerApi\Model\Utilisation;
use SignNet\ResellerApi\Support\Clock;
use SignNet\ResellerApi\Support\RateLimitInfo;
use SignNet\ResellerApi\Support\Sleeper;
use SignNet\ResellerApi\Support\SystemClock;
use SignNet\ResellerApi\Support\SystemSleeper;

/**
 * Sign.net's reseller API, which is the reseller console's own (/console/{slug}/reseller/*) called
 * with an API key's access token: one method per endpoint.
 *
 * Every method throws an ApiException subclass when the call fails and \InvalidArgumentException
 * when an argument is unusable before anything is sent.
 */
final class ResellerClient
{
    /** The most people Sign.net adds at once. */
    public const MAX_PEOPLE = 500;

    private const PERIOD_PATTERN = '/^\d{4}-(0[1-9]|1[0-2])$/D';

    /** The most rows Sign.net answers on a page of a catalogue, which it caps at 100 entries: one page holds it all. */
    private const PAGE_SIZE = 100;
    /** The most people it answers on a page. */
    private const PEOPLE_PAGE_SIZE = 200;
    private const MAX_PAGES = 50;

    private readonly TokenProvider $tokens;
    private readonly AuthorizedSender $authorized;
    private readonly ConsoleSlug $slugs;
    private readonly ConsoleSender $sender;

    public function __construct(
        private readonly ClientConfig $config,
        Transport $transport,
        TokenStore $tokenStore,
        ?Clock $clock = null,
        ?Sleeper $sleeper = null,
    ) {
        $clock ??= new SystemClock();
        $sleeper ??= new SystemSleeper();
        $this->tokens = new TokenProvider($config, $transport, $tokenStore, $clock, $sleeper);
        $this->authorized = new AuthorizedSender(
            new RequestFactory($config),
            new RequestSender($transport, new ErrorMapper($clock), $sleeper, $config->retriesTimeouts),
            $this->tokens,
            $clock,
        );
        $this->slugs = new ConsoleSlug($this->authorized, $this->tokens, $config->timeout);
        $this->sender = new ConsoleSender($this->authorized, $this->slugs);
    }

    /**
     * The scopes the API key grants, from the current access token (minted when none is stored).
     *
     * @return list<string>
     *
     * @throws ApiException
     */
    public function grantedScopes(): array
    {
        return $this->tokens->token()->scopes;
    }

    /**
     * @throws ApiException
     */
    public function provisionPrivateLabel(ProvisionRequest $request): ProvisionResult
    {
        return $this->call('POST', '/private-labels', $request->toArray(), $this->config->provisionTimeout)
            ->data([ProvisionResult::class, 'fromArray']);
    }

    /**
     * @return list<PrivateLabelSummary>
     *
     * @throws ApiException
     */
    public function listPrivateLabels(): array
    {
        return $this->call('GET', '/private-labels')->data(
            static fn (array $data): array => Payload::of($data)
                ->decodeList('privateLabels', [PrivateLabelSummary::class, 'fromArray']),
        );
    }

    /**
     * @throws ApiException
     * @throws \InvalidArgumentException When an argument is blank or unusable in a URL.
     */
    public function getPrivateLabel(string $tenantId): PrivateLabel
    {
        return $this->call('GET', self::path('/private-labels/%s', $tenantId))
            ->data([PrivateLabel::class, 'fromArray']);
    }

    /**
     * Deletes the private label for good. Its hostname becomes free again only when its domain was
     * never connected; otherwise the deleted label keeps it.
     *
     * @throws PrivateLabelGoneException When it was deleted before, as every other call about it answers too.
     * @throws ApiException
     * @throws \InvalidArgumentException When an argument is blank or unusable in a URL.
     */
    public function deprovisionPrivateLabel(string $tenantId): void
    {
        $this->call('DELETE', self::path('/private-labels/%s', $tenantId))->requireOk();
    }

    /**
     * @param string|null $reason Shown to the reseller and Sign.net staff, never to the tenant's users.
     *
     * @throws ApiException
     * @throws \InvalidArgumentException When an argument is blank or unusable in a URL.
     */
    public function suspendPrivateLabel(string $tenantId, ?string $reason = null): SuspensionState
    {
        return $this->call('POST', self::path('/private-labels/%s/suspend', $tenantId), self::optional([
            'reason' => $reason,
        ]))->data([SuspensionState::class, 'fromArray']);
    }

    /**
     * @throws ApiException
     * @throws \InvalidArgumentException When an argument is blank or unusable in a URL.
     */
    public function unsuspendPrivateLabel(string $tenantId): SuspensionState
    {
        return $this->call('POST', self::path('/private-labels/%s/unsuspend', $tenantId), [])
            ->data([SuspensionState::class, 'fromArray']);
    }

    /**
     * Retries attaching the private label's hostname to the hosting platform.
     *
     * @throws ApiException
     * @throws \InvalidArgumentException When an argument is blank or unusable in a URL.
     */
    public function attachDomain(string $tenantId): DomainSetup
    {
        return $this->call('POST', self::path('/private-labels/%s/domain/attach', $tenantId), [])->data(
            static fn (array $data): DomainSetup => Payload::of($data)
                ->decode('domainSetup', [DomainSetup::class, 'fromArray']),
        );
    }

    /**
     * @return list<PortalUser>
     *
     * @throws ApiException
     * @throws \InvalidArgumentException When an argument is blank or unusable in a URL.
     */
    public function listUsers(string $tenantId): array
    {
        return $this->call('GET', self::path('/private-labels/%s/members', $tenantId))->data(
            static fn (array $data): array => Payload::of($data)
                ->decodeList('members', [PortalUser::class, 'fromArray']),
        );
    }

    /**
     * The owner of every private label that has one, in a call for each 200 of them.
     *
     * @return array<string, PortalUser> By tenant id.
     *
     * @throws ApiException
     */
    public function listOwners(): array
    {
        $rows = self::everyPage(
            fn (int $page): Exchange => $this->call(
                'GET',
                sprintf('/people?role=owner&page=%d&pageSize=%d', $page, self::PEOPLE_PAGE_SIZE),
            ),
            'people',
            static fn (array $row): array => [Payload::of($row)->string('tenantId'), PortalUser::fromArray($row)],
        );

        return array_column($rows, 1, 0);
    }

    /**
     * Adds a member, or reuses the tenant's existing user with that email.
     *
     * @param bool $isAdmin Makes them an administrator, someone already on the tenant included. False
     *     leaves an administrator one.
     *
     * @throws ApiException
     * @throws \InvalidArgumentException When an argument is blank or unusable in a URL.
     */
    public function addUser(
        string $tenantId,
        string $email,
        string $firstName,
        string $lastName,
        bool $isAdmin = false,
    ): AddUserResult {
        Assert::notBlank('email', $email);
        Assert::notBlank('first name', $firstName);
        Assert::notBlank('last name', $lastName);

        return $this->call('POST', self::path('/private-labels/%s/users', $tenantId), [
            'email' => $email,
            'firstName' => $firstName,
            'lastName' => $lastName,
            'isAdmin' => $isAdmin,
        ])->data([AddUserResult::class, 'fromArray']);
    }

    /**
     * Adds people to the private label, all under one check that its seats suffice. Someone who cannot be added is
     * reported and does not hold up the others, and someone who has a seat already keeps it, so a list can be sent
     * again after a lost answer.
     *
     * @param list<NewPerson> $people At most MAX_PEOPLE.
     *
     * @throws ApiException
     * @throws \InvalidArgumentException When nobody, or too many people, are listed.
     */
    public function addPeople(string $hostname, array $people): AddedPeople
    {
        Assert::notBlank('hostname', $hostname);
        if ($people === [] || count($people) > self::MAX_PEOPLE) {
            throw new \InvalidArgumentException(sprintf('List between 1 and %d people.', self::MAX_PEOPLE));
        }

        return $this->authorized->send('POST', '/console/users/import', [
            'domain' => $hostname,
            'people' => array_map(static fn (NewPerson $person): array => $person->toArray(), $people),
        ], $this->config->provisionTimeout)->data([AddedPeople::class, 'fromArray']);
    }

    /**
     * @throws ApiException
     * @throws \InvalidArgumentException When an argument is blank or unusable in a URL.
     */
    public function removeUser(string $tenantId, string $userId): void
    {
        $this->call('DELETE', self::path('/private-labels/%s/users/%s', $tenantId, $userId))->requireOk();
    }

    /**
     * Sends the user a new set-password email. Sign.net limits how often a person is sent one, and refuses one
     * too many with how long to wait.
     *
     * @throws ApiException A RateLimitedException when it is too soon.
     * @throws \InvalidArgumentException When an argument is blank or unusable in a URL.
     */
    public function resendInvite(string $tenantId, string $userId): void
    {
        $this->call('POST', self::path('/private-labels/%s/users/%s/invite', $tenantId, $userId), [])->requireOk();
    }

    /**
     * @throws ApiException
     * @throws \InvalidArgumentException When the hostname is blank or unusable in a URL.
     */
    public function getBranding(string $hostname): Branding
    {
        return $this->authorized
            ->send('GET', self::path('/tenant/%s/config.json', $hostname), null, $this->config->timeout)
            ->decode([Branding::class, 'fromArray']);
    }

    /**
     * Changes a portal's colours, which it may take up to five minutes to show.
     *
     * @param array<string, string|null> $colors A PortalColor name => hex; a colour left out stays as it is. Null,
     *     for the footer alone, gives it back the colour of the portal's own design.
     *
     * @throws ApiException
     * @throws \InvalidArgumentException When the hostname is blank, or a name is not a colour's.
     */
    public function updateColors(string $hostname, array $colors): void
    {
        Assert::notBlank('hostname', $hostname);
        if (array_diff(array_keys($colors), PortalColor::ALL) !== []) {
            throw new \InvalidArgumentException('A portal colour has an unknown name.');
        }

        $this->authorized->send(
            'POST',
            '/console/tenant/update-colors',
            ['domain' => $hostname] + $colors,
            $this->config->timeout,
        )->requireOk();
    }

    /**
     * Replaces a portal's logos; one that is null stays as it is.
     *
     * @param LogoImage|null $header For the top bar and the footer. Sign.net fits it in 270 × 90 pixels.
     * @param LogoImage|null $signIn For the sign-in page. Sign.net fits it in 500 × 500 pixels.
     *
     * @throws ApiException
     * @throws \InvalidArgumentException When the hostname is blank, or there is no logo.
     */
    public function uploadLogos(string $hostname, ?LogoImage $header, ?LogoImage $signIn): void
    {
        Assert::notBlank('hostname', $hostname);
        $logos = array_filter(['logo' => $header, 'bannerLogo' => $signIn]);
        if ($logos === []) {
            throw new \InvalidArgumentException('Give at least one logo.');
        }
        $form = new MultipartForm();
        $form->addField('data', json_encode(['domain' => $hostname], JSON_THROW_ON_ERROR));
        foreach ($logos as $name => $logo) {
            $form->addFile($name, $logo->contents, $logo->mimeType);
        }

        $origin = $this->config->uploadBaseUrl ?? $this->slugs->uploadUrl() ?? $this->config->baseUrl;
        $this->authorized->upload($origin . '/console/tenant/upload-logos', $form, $this->config->timeout)
            ->requireOk();
    }

    /**
     * Gives a portal the logos of another, in place of its own.
     *
     * @throws ApiException
     * @throws \InvalidArgumentException When a hostname is blank.
     */
    public function copyLogos(string $fromHostname, string $toHostname): void
    {
        Assert::notBlank('hostname', $fromHostname);
        Assert::notBlank('hostname', $toHostname);

        $this->authorized->send(
            'POST',
            '/console/tenant/copy-logos',
            ['from' => $fromHostname, 'to' => $toHostname],
            $this->config->timeout,
        )->requireOk();
    }

    /**
     * @throws ApiException
     */
    public function getSupportContact(): SupportContact
    {
        return $this->authorized->send('GET', '/console/dashboard', null, $this->config->timeout)
            ->data([SupportContact::class, 'fromArray']);
    }

    /**
     * @return SupportContact As Sign.net now has it.
     *
     * @throws ApiException
     */
    public function updateSupportContact(SupportContact $contact): SupportContact
    {
        return $this->call('POST', '/support-contact', $contact->toArray())->data([SupportContact::class, 'fromArray']);
    }

    /**
     * @return list<PackageSummary>
     *
     * @throws ApiException
     */
    public function listPackages(): array
    {
        return $this->search('/billing/packages/search', 'packages', [PackageSummary::class, 'fromArray']);
    }

    /**
     * @throws ApiException
     * @throws \InvalidArgumentException When the package id is blank.
     */
    public function getPackage(string $packageId): Package
    {
        Assert::notBlank('package id', $packageId);

        return $this->call('POST', '/billing/packages/get', ['id' => $packageId], isReadOnly: true)
            ->data([Package::class, 'fromArray']);
    }

    /**
     * @return string The new package id.
     *
     * @throws ApiException
     */
    public function createPackage(PackageInput $package): string
    {
        return $this->call('POST', '/billing/packages', $package->toArray())->data(
            static fn (array $data): string => Payload::of($data)->string('id'),
        );
    }

    /**
     * @throws ApiException
     * @throws \InvalidArgumentException When the package id is blank.
     */
    public function updatePackage(string $packageId, PackageUpdate $update): void
    {
        Assert::notBlank('package id', $packageId);

        $this->call('POST', '/billing/packages/update', ['id' => $packageId] + $update->toArray())->requireOk();
    }

    /**
     * @return list<AddonSummary>
     *
     * @throws ApiException
     */
    public function listAddons(): array
    {
        return $this->search('/billing/addons/search', 'addons', [AddonSummary::class, 'fromArray']);
    }

    /**
     * @throws ApiException
     * @throws \InvalidArgumentException When the add-on id is blank.
     */
    public function getAddon(string $addonId): Addon
    {
        Assert::notBlank('add-on id', $addonId);

        return $this->call('POST', '/billing/addons/get', ['id' => $addonId], isReadOnly: true)
            ->data([Addon::class, 'fromArray']);
    }

    /**
     * @return string The new add-on id.
     *
     * @throws ApiException
     */
    public function createAddon(AddonInput $addon): string
    {
        return $this->call('POST', '/billing/addons', $addon->toArray())->data(
            static fn (array $data): string => Payload::of($data)->string('id'),
        );
    }

    /**
     * @throws ApiException
     * @throws \InvalidArgumentException When the add-on id is blank.
     */
    public function updateAddon(string $addonId, AddonUpdate $update): void
    {
        Assert::notBlank('add-on id', $addonId);

        $this->call('POST', '/billing/addons/update', ['id' => $addonId] + $update->toArray())->requireOk();
    }

    /**
     * @return Assignment|null Null when the private label holds no package.
     *
     * @throws ApiException
     * @throws \InvalidArgumentException When an argument is blank or unusable in a URL.
     */
    public function getAssignment(string $tenantId): ?Assignment
    {
        return $this->call('GET', self::path('/private-labels/%s/package', $tenantId))->data(
            static fn (array $data): ?Assignment => Payload::of($data)
                ->decodeOrNull('assignment', [Assignment::class, 'fromArray']),
        );
    }

    /**
     * Assigns a package, spending the reseller's allowance at once. Over the allowance, nothing
     * is written and the outcome asks for confirmation: call again with its confirmation key.
     *
     * @throws ApiException
     * @throws \InvalidArgumentException When an argument is blank or unusable in a URL.
     */
    public function assignPackage(
        string $tenantId,
        string $packageId,
        ?string $confirmationKey = null,
    ): AllocationOutcome {
        Assert::notBlank('package id', $packageId);

        return $this->call('POST', self::path('/private-labels/%s/package', $tenantId), self::optional([
            'packageId' => $packageId,
            'confirmationKey' => $confirmationKey,
        ]))->data([AllocationOutcome::class, 'fromArray']);
    }

    /**
     * @throws ApiException
     * @throws \InvalidArgumentException When an argument is blank or unusable in a URL.
     */
    public function unassignPackage(string $tenantId): void
    {
        $this->call('DELETE', self::path('/private-labels/%s/package', $tenantId))->requireOk();
    }

    /**
     * Attaches $quantity units of an add-on. Over the allowance, nothing is written and the
     * outcome asks for confirmation: call again with its confirmation key.
     *
     * @throws ApiException
     * @throws \InvalidArgumentException When an argument is blank or unusable in a URL.
     */
    public function attachAddon(
        string $tenantId,
        string $addonId,
        int $quantity,
        ?string $confirmationKey = null,
    ): AllocationOutcome {
        Assert::notBlank('add-on id', $addonId);

        return $this->call('POST', self::path('/private-labels/%s/package/addons', $tenantId), self::optional([
            'addonId' => $addonId,
            'quantity' => $quantity,
            'confirmationKey' => $confirmationKey,
        ]))->data([AllocationOutcome::class, 'fromArray']);
    }

    /**
     * @throws ApiException
     * @throws \InvalidArgumentException When an argument is blank or unusable in a URL.
     */
    public function removeAddon(string $tenantId, string $subscriptionAddonId): void
    {
        $this->call(
            'DELETE',
            self::path('/private-labels/%s/package/addons/%s', $tenantId, $subscriptionAddonId),
        )->requireOk();
    }

    /**
     * @throws ApiException
     */
    public function getQuota(): Quota
    {
        return $this->call('GET', '/billing/quota')->data([Quota::class, 'fromArray']);
    }

    /**
     * What every live private label used in the reseller's current cycle, against what it holds.
     *
     * @throws ApiException
     */
    public function getUtilisation(): Utilisation
    {
        $utilisation = $this->utilisationPage(1);
        for ($page = 2; $page <= self::MAX_PAGES; $page++) {
            if (count($utilisation->privateLabels) >= $utilisation->total) {
                break;
            }
            $next = $this->utilisationPage($page);
            if ($next->privateLabels === []) {
                break;
            }
            $utilisation = $utilisation->withPage($next);
        }

        return $utilisation;
    }

    /**
     * @throws ApiException
     */
    public function getPoints(): Points
    {
        return $this->call('GET', '/billing/points')->data([Points::class, 'fromArray']);
    }

    /**
     * @param string|null $period A calendar month, YYYY-MM (UTC); null for the current month.
     *
     * @throws ApiException
     * @throws \InvalidArgumentException When the period is not written as YYYY-MM.
     */
    public function getUsage(?string $period = null): Usage
    {
        if ($period !== null && preg_match(self::PERIOD_PATTERN, $period) !== 1) {
            throw new \InvalidArgumentException('The usage period must be a calendar month written as YYYY-MM.');
        }
        $query = $period === null ? '' : '?period=' . rawurlencode($period);

        return $this->call('GET', '/usage' . $query)->data([Usage::class, 'fromArray']);
    }

    /**
     * The rate-limit headers of the latest API answer (token calls excluded), for pacing bulk work.
     *
     * @phpstan-impure
     */
    public function lastRateLimit(): ?RateLimitInfo
    {
        return $this->authorized->lastRateLimit();
    }

    private function utilisationPage(int $page): Utilisation
    {
        return $this->call('GET', sprintf('/billing/utilisation?page=%d&pageSize=%d', $page, self::PAGE_SIZE))
            ->data([Utilisation::class, 'fromArray']);
    }

    /**
     * Every row of a catalogue.
     *
     * @template T
     *
     * @param callable(array<mixed>): T $decoder
     *
     * @return list<T>
     *
     * @throws ApiException
     */
    private function search(string $path, string $listKey, callable $decoder): array
    {
        return self::everyPage(
            fn (int $page): Exchange => $this->call(
                'POST',
                $path,
                ['query' => '', 'page' => $page, 'pageSize' => self::PAGE_SIZE],
                isReadOnly: true,
            ),
            $listKey,
            $decoder,
        );
    }

    /**
     * Every row of a list that Sign.net answers page by page.
     *
     * @template T
     *
     * @param callable(int): Exchange $read Asks for a page by its number, from 1.
     * @param callable(array<mixed>): T $decoder
     *
     * @return list<T>
     *
     * @throws ApiException
     */
    private static function everyPage(callable $read, string $listKey, callable $decoder): array
    {
        $rows = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $exchange = $read($page);
            $found = $exchange->data(
                static fn (array $data): array => Payload::of($data)->decodeList($listKey, $decoder),
            );
            $total = $exchange->data(static fn (array $data): int => Payload::of($data)->int('total'));
            array_push($rows, ...$found);
            if ($found === [] || count($rows) >= $total) {
                break;
            }
        }

        return $rows;
    }

    /**
     * @param string $path After /console/{slug}/reseller.
     * @param array<string, mixed>|null $payload
     * @param bool $isReadOnly A POST that only reads, such as a catalogue search; retried as a GET is.
     */
    private function call(
        string $method,
        string $path,
        ?array $payload = null,
        ?int $timeoutSeconds = null,
        bool $isReadOnly = false,
    ): Exchange {
        return $this->sender->send($method, $path, $payload, $timeoutSeconds ?? $this->config->timeout, $isReadOnly);
    }

    /**
     * Fills the %s placeholders of $template with URL-encoded path segments.
     */
    private static function path(string $template, string ...$segments): string
    {
        return vsprintf($template, array_map([self::class, 'segment'], $segments));
    }

    private static function segment(string $value): string
    {
        if (trim($value) === '' || $value === '.' || $value === '..') {
            throw new \InvalidArgumentException('An identifier in the request path must not be blank, "." or "..".');
        }

        return rawurlencode($value);
    }

    /**
     * Drops the keys whose value is null: the backend refuses null for an optional field.
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private static function optional(array $fields): array
    {
        return array_filter($fields, static fn (mixed $value): bool => $value !== null);
    }
}
