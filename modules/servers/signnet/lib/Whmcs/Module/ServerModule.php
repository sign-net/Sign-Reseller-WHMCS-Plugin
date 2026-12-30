<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Module;

use SignNet\ResellerApi\Auth\Scope;
use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\PrivateLabelGoneException;
use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\ResellerApi\ResellerClient;
use SignNet\Whmcs\Admin\SignNetServers;
use SignNet\Whmcs\Catalogue\WhmcsCatalogue;
use SignNet\Whmcs\ClientFactory;
use SignNet\Whmcs\Customer\CustomerArea;
use SignNet\Whmcs\Customer\CustomerRequest;
use SignNet\Whmcs\Db\OrphanedLinkException;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Db\ServiceLink;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Db\WhmcsServices;
use SignNet\Whmcs\Import\PortalImport;
use SignNet\Whmcs\Patience;
use SignNet\Whmcs\Provisioning\DomainState;
use SignNet\Whmcs\Provisioning\InvalidOrderException;
use SignNet\Whmcs\Provisioning\LifecycleService;
use SignNet\Whmcs\Provisioning\PlanException;
use SignNet\Whmcs\Provisioning\PortalDeletion;
use SignNet\Whmcs\Provisioning\ProductSettings;
use SignNet\Whmcs\Provisioning\ProvisionService;
use SignNet\Whmcs\Provisioning\ServiceBusyException;
use SignNet\Whmcs\Provisioning\ServiceLock;
use SignNet\Whmcs\Provisioning\TerminationService;
use SignNet\Whmcs\Support\ErrorText;
use SignNet\Whmcs\Support\Html;
use SignNet\Whmcs\Support\RequestOrigin;
use SignNet\Whmcs\Support\Settings;
use SignNet\Whmcs\Support\Texts;
use SignNet\Whmcs\Usage\UsageReader;
use SignNet\Whmcs\Usage\UsageReading;
use SignNet\Whmcs\Usage\UsageRepository;
use SignNet\Whmcs\Version;
use WHMCS\Service\Addon;

/**
 * What the signnet_* functions WHMCS calls do. Every entry point answers WHMCS in its own terms
 * ("success" or a message) and never lets an exception reach it.
 */
final class ServerModule
{
    private const REQUIRED_SCOPES = [Scope::READ, Scope::PROVISION, Scope::PACKAGES];
    private const NOT_FOR_PRODUCT_ADDONS = 'Sign.net extras are sold as configurable options, not as product add-ons. '
        . 'Set this add-on\'s module to none. Nothing was changed on the portal.';

    /**
     * The service page's buttons that wait here for any other command on the service. Those that apply its plan
     * wait inside, and the rest save only what they read or changed.
     */
    private const RUN_ALONE = ['allowDeletion', 'linkPortal', 'unlinkPortal'];

    /** The commands after which what was read of the portal before is out of date. */
    private const CHANGE_THE_PORTAL = [
        'CreateAccount',
        'ChangePackage',
        'SuspendAccount',
        'UnsuspendAccount',
        'TerminateAccount',
        'applyPlan',
        'approveOverAllowance',
    ];

    /** What the portals used is read for all of them at once, so not for every click. */
    private const USAGE_REFRESH_SECONDS = 60;

    /**
     * @return array<string, mixed>
     */
    public static function metaData(): array
    {
        return [
            'DisplayName' => 'Sign.net Private Label',
            'APIVersion' => '1.1',
            'RequiresServer' => true,
            'DefaultSSLPort' => '443',
            'DefaultNonSSLPort' => '80',
            // Which field of a service names its portal in what UsageMetrics answers.
            'ListAccountsUniqueIdentifierField' => 'username',
        ];
    }

    /**
     * The product's Module Settings. WHMCS stores them by position: only ever append.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function configOptions(): array
    {
        return [
            'Sign.net package' => [
                'Type' => 'text',
                'Size' => '40',
                'Loader' => 'signnet_PackageLoader',
                'SimpleMode' => true,
                'Description' => 'The Sign.net package every service of this product holds.',
            ],
            'Orders over the allowance' => [
                'Type' => 'dropdown',
                'Options' => ProductSettings::OVER_ALLOWANCE_CHOICES,
                'Default' => ProductSettings::OVER_ALLOWANCE_HOLD,
                'SimpleMode' => true,
                'Description' => 'What happens to an order that would take you past your Sign.net allowance.',
            ],
            'Automated termination' => [
                'Type' => 'dropdown',
                'Options' => ProductSettings::TERMINATION_CHOICES,
                'Default' => ProductSettings::TERMINATE_ON_CANCELLATION_REQUEST,
                'SimpleMode' => true,
                'Description' => 'When Terminate may delete a portal, whoever runs it. Deleting cannot be undone, '
                    . 'and an address whose domain was connected can never be used again. "Allow deletion" on the '
                    . 'service page lets one Terminate through that this setting refuses.',
            ],
            'Usage' => [
                'Type' => 'dropdown',
                'Options' => ProductSettings::USAGE_CHOICES,
                'Default' => ProductSettings::USAGE_HIDDEN,
                'SimpleMode' => true,
                'Description' => 'Whether customers see how much of their package their portal has used. To charge for '
                    . 'use past the package, choose the last, then turn on and price the metrics on this page.',
            ],
            'People on the portal' => [
                'Type' => 'dropdown',
                'Options' => ProductSettings::PEOPLE_CHOICES,
                'Default' => ProductSettings::PEOPLE_HIDDEN,
                'SimpleMode' => true,
                'Description' => 'Whether customers can see, add and remove the people on their portal from WHMCS\'s '
                    . 'client area. You are billed for every person past your allowance, so charge for extra seats '
                    . 'before you let them add any number.',
            ],
            'Colours and logos' => [
                'Type' => 'dropdown',
                'Options' => ProductSettings::BRANDING_CHOICES,
                'Default' => ProductSettings::BRANDING_HIDDEN,
                'SimpleMode' => true,
                'Description' => 'Whether customers can change their portal\'s colours and logos from WHMCS\'s client '
                    . 'area.',
            ],
        ];
    }

    /**
     * The package choices for the first Module Setting: the active packages, then the archived ones a product still
     * sells. Without its own package in the list, that product might show another, and be given it when saved.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, string> Package id => label.
     *
     * @throws \RuntimeException WHMCS shows the message instead of the choices.
     */
    public static function packageOptions(array $params): array
    {
        try {
            Schema::ensure();
            $active = [];
            $archived = [];
            foreach (self::catalogueClient($params)->listPackages() as $package) {
                $label = sprintf('%s (%s)', $package->name, $package->code);
                if ($package->isActive) {
                    $active[$package->packageId] = $label;
                } elseif (WhmcsCatalogue::signNetProductsSelling($package->packageId) !== []) {
                    $archived[$package->packageId] = $label . ' (archived)';
                }
            }
            $options = $active + $archived;
        } catch (ApiException | \InvalidArgumentException $exception) {
            throw new \RuntimeException(ErrorText::describe($exception), 0, $exception);
        }
        if ($options === []) {
            throw new \RuntimeException('Create a package on the Sign.net Reseller addon\'s Packages page first.');
        }

        return $options;
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array{success: bool, error: string}
     */
    public static function testConnection(array $params): array
    {
        try {
            Schema::ensure();
            $client = ClientFactory::fromParams($params, Patience::Page);
            $missing = array_values(array_diff(self::REQUIRED_SCOPES, $client->grantedScopes()));
            if ($missing !== []) {
                return ['success' => false, 'error' => 'The API key lacks ' . implode(', ', $missing)
                    . '. Create a key with reseller:read, reseller:provision and reseller:packages.'];
            }
            $quota = $client->getQuota();
        } catch (\Throwable $exception) {
            return ['success' => false, 'error' => ErrorText::describe($exception)];
        }
        if (!$quota->hasPlan()) {
            return ['success' => false, 'error' => 'Connected, but Sign.net has not put your reseller account on '
                . 'a plan yet, so no package can be assigned. Contact Sign.net.'];
        }

        return ['success' => true, 'error' => ''];
    }

    /**
     * @param array<string, mixed> $params
     */
    public static function createAccount(array $params): string
    {
        if (PortalImport::isRunning()) {
            // WHMCS accepts an import's order without Create. If it runs it all the same, the portal is there already.
            return ProvisionService::SUCCESS;
        }

        return self::run($params, 'CreateAccount', static function () use ($params): string {
            try {
                $provisioning = self::provisioning($params);
            } catch (\InvalidArgumentException $exception) {
                self::recordUnsentOrder($params, $exception->getMessage());

                throw $exception;
            }

            return $provisioning->create($params);
        });
    }

    /**
     * @param array<string, mixed> $params
     */
    public static function changePackage(array $params): string
    {
        return self::run(
            $params,
            'ChangePackage',
            static fn (): string => self::provisioning($params)->applyPlan($params),
        );
    }

    /**
     * @param array<string, mixed> $params
     */
    public static function suspendAccount(array $params): string
    {
        return self::runAlone(
            $params,
            'SuspendAccount',
            static fn (): string => self::lifecycle($params)->suspend($params),
        );
    }

    /**
     * @param array<string, mixed> $params
     */
    public static function unsuspendAccount(array $params): string
    {
        return self::runAlone(
            $params,
            'UnsuspendAccount',
            static fn (): string => self::lifecycle($params)
                ->unsuspend($params, RequestOrigin::ofThisRequest()->isServicePage()),
        );
    }

    /**
     * @param array<string, mixed> $params
     */
    public static function terminateAccount(array $params): string
    {
        return self::runAlone(
            $params,
            'TerminateAccount',
            static fn (): string => (new TerminationService(
                static fn (): ResellerClient => ClientFactory::fromParams($params),
                new ServiceRepository(),
            ))->terminate($params),
        );
    }

    /**
     * @return array<string, string> Button label => the signnet_ function it runs.
     */
    public static function adminCustomButtons(): array
    {
        return [
            'Refresh from Sign.net' => 'refresh',
            'Apply plan' => 'applyPlan',
            'Approve over-allowance & retry' => 'approveOverAllowance',
            'Retry domain attach' => 'retryDomainAttach',
            'Resend owner invite' => 'resendOwnerInvite',
            'Allow deletion' => 'allowDeletion',
            'Link existing portal' => 'linkPortal',
            'Unlink (keeps the portal)' => 'unlinkPortal',
        ];
    }

    /**
     * @param array<string, mixed> $params
     */
    public static function customAction(array $params, string $action): string
    {
        $portal = static fn (): CustomActions => self::customActions($params, Patience::Command);
        $links = new LinkActions(new ServiceRepository());
        $work = static fn (): string => match ($action) {
            'applyPlan' => self::provisioning($params)->applyPlan($params),
            'approveOverAllowance' => self::approveOverAllowance($params),
            'refresh' => self::refreshed($params, $portal()->refresh($params)),
            'retryDomainAttach' => $portal()->retryDomainAttach($params),
            'resendOwnerInvite' => $portal()->resendOwnerInvite($params),
            'allowDeletion' => $links->allowDeletion($params),
            'linkPortal' => $portal()->linkPortal($params),
            'unlinkPortal' => $links->unlinkPortal($params),
            default => throw new \InvalidArgumentException('Unknown Sign.net action ' . $action . '.'),
        };

        return in_array($action, self::RUN_ALONE, true)
            ? self::runAlone($params, $action, $work)
            : self::run($params, $action, $work);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, string>
     */
    public static function adminTabFields(array $params): array
    {
        if (self::isProductAddon($params)) {
            return ['Sign.net portal' => Html::escape(self::NOT_FOR_PRODUCT_ADDONS)];
        }
        try {
            Schema::ensure();
            [$link, $label, $error] = self::portal($params, Patience::OnePortal);

            return AdminTab::fields(
                $link,
                $label,
                self::usage($label),
                ProductSettings::fromParams($params)->chargesExtraUse(),
                $error,
                WhmcsServices::status((int) $params['serviceid']),
                (string) ($params['clientsdetails']['email'] ?? ''),
            ) + PortalLinks::field($link);
        } catch (\Throwable $exception) {
            $error = ErrorText::describe($exception);
            PageFailureLog::note('service page', $params, $error);

            return ['Sign.net portal' => 'Unavailable: ' . Html::escape($error)];
        }
    }

    /**
     * The service's Overview, or the page the customer asked for to manage their portal. They read only that it
     * cannot be shown; the activity log says why.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed> Empty when there is nothing to show.
     */
    public static function clientArea(array $params): array
    {
        if (self::isProductAddon($params)) {
            return [];
        }
        $serviceId = (int) $params['serviceid'];
        try {
            Schema::ensure();
            [$link, $label, $error] = self::portal($params, Patience::Page);
            $status = WhmcsServices::status($serviceId);
            $area = CustomerArea::of($params, $link, $label, $status);
            $page = $area?->page(CustomerRequest::current());
            if ($page !== null) {
                return $page;
            }
            $usage = ProductSettings::fromParams($params)->showsUsage() ? self::usage($label) : null;
            $variables = [
                'usage' => $usage === null ? null : ClientUsage::variables($usage),
                'pages' => $area?->links() ?? [],
            ] + ClientAreaView::variables($serviceId, $link, $label, $error !== null, $status);
        } catch (\Throwable $exception) {
            $error = ErrorText::describe($exception);
            $variables = ClientAreaView::variables($serviceId, null, null, true, null);
        }
        if ($error !== null) {
            PageFailureLog::note('client area', $params, $error);
        }

        return [
            'tabOverviewModuleOutputTemplate' => 'templates/overview.tpl',
            'templateVariables' => ['signnet' => $variables + ['csrfToken' => generate_token('plain')]],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function clientAreaAllowedFunctions(): array
    {
        return ['Check DNS again' => 'checkDomain'];
    }

    /**
     * The client area's "Check again". A failure is told in fixed words, and the reason, written for administrators,
     * goes to the activity log.
     *
     * @param array<string, mixed> $params
     *
     * @return string HTML, because WHMCS's themes print it as it is. Quotes need no encoding there, so they also read
     *     right should WHMCS encode it first.
     */
    public static function checkDomain(array $params): string
    {
        $result = self::run(
            $params,
            'checkDomain',
            static fn (): string => self::customActions($params, Patience::OnePortal)->checkDomain($params),
        );
        if ($result === ProvisionService::SUCCESS) {
            return $result;
        }
        if ($result !== CustomActions::CHECK_LATER) {
            $serviceId = (int) ($params['serviceid'] ?? 0);
            logActivity(
                sprintf('Sign.net: "Check again" on service #%d failed: %s', $serviceId, $result),
                (int) ($params['userid'] ?? 0),
            );
            $result = 'signnet_dns_check_failed';
        }

        return htmlspecialchars(Texts::forCustomer()->get($result), ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Lets the held service go past the allowance once, then runs it again: the plan for a service
     * with a portal, and Create for one still waiting to be set up (so WHMCS activates it and sends
     * its welcome email) or waiting for a new portal.
     *
     * @param array<string, mixed> $params
     */
    private static function approveOverAllowance(array $params): string
    {
        $serviceId = (int) $params['serviceid'];
        $provisioning = self::provisioning($params);
        $hasPortal = $provisioning->approveOverAllowance($serviceId)->isLive();
        if ($hasPortal && WhmcsServices::status($serviceId) !== 'Pending') {
            return $provisioning->applyPlan($params);
        }
        $result = localAPI('ModuleCreate', ['serviceid' => $serviceId]);

        return ($result['result'] ?? '') === 'success'
            ? ProvisionService::SUCCESS
            : (string) ($result['message'] ?? 'WHMCS could not run Create for this service.');
    }

    /**
     * Runs a command that changes the service or its portal, once any other on that service is done.
     *
     * @param array<string, mixed> $params
     * @param \Closure(): string $work
     */
    private static function runAlone(array $params, string $action, \Closure $work): string
    {
        return self::run(
            $params,
            $action,
            static fn (): string => ServiceLock::run((int) $params['serviceid'], $work),
        );
    }

    /**
     * @param array<string, mixed> $params
     * @param \Closure(): string $work
     */
    private static function run(array $params, string $action, \Closure $work): string
    {
        if (self::isProductAddon($params)) {
            return self::NOT_FOR_PRODUCT_ADDONS;
        }
        try {
            Schema::ensure();
            $result = in_array($action, self::CHANGE_THE_PORTAL, true) ? self::changing($params, $work) : $work();
        } catch (PlanException | InvalidOrderException | OrphanedLinkException | ServiceBusyException $exception) {
            $result = $exception->getMessage();
        } catch (PrivateLabelGoneException $exception) {
            $result = self::portalGone($params, $exception);
        } catch (ApiException $exception) {
            // The transport already put the failed call in the module log.
            $result = ErrorText::describe($exception);
        } catch (\Throwable $exception) {
            $result = ErrorText::describe($exception);
            self::logFailure($action, (int) ($params['serviceid'] ?? 0), $exception);
        }

        return $result;
    }

    private static function logFailure(string $action, int $serviceId, \Throwable $exception): void
    {
        logModuleCall(
            Version::MODULE,
            $action,
            'service #' . $serviceId,
            $exception::class . ': ' . ErrorText::describe($exception),
        );
    }

    /**
     * Whether WHMCS runs the module for a product add-on. It then passes the id of the service the add-on belongs
     * to, whose portal the add-on must not change, suspend or delete.
     *
     * @param array<string, mixed> $params
     */
    private static function isProductAddon(array $params): bool
    {
        return (int) ($params['addonId'] ?? 0) > 0 || ($params['model'] ?? null) instanceof Addon;
    }

    /**
     * Runs a command that changes the portal. Even one that fails may have made part of its change, so what was
     * read of the portal before is out of date either way, and the next page reads it again.
     *
     * @param array<string, mixed> $params
     * @param \Closure(): string $work
     */
    private static function changing(array $params, \Closure $work): string
    {
        try {
            return $work();
        } finally {
            $tenantId = (new ServiceRepository())->find((int) $params['serviceid'])?->tenantId;
            if ($tenantId !== null) {
                PortalCache::ofServer($params)->forget($tenantId);
                (new UsageReader((int) ($params['serverid'] ?? 0)))->readSoon();
            }
        }
    }

    /**
     * "Refresh from Sign.net" reads what the portals used too. That it could not is in the module log: the portal
     * itself was read.
     *
     * @param array<string, mixed> $params
     */
    private static function refreshed(array $params, string $result): string
    {
        (new UsageReader((int) ($params['serverid'] ?? 0)))->refresh(self::USAGE_REFRESH_SECONDS);

        return $result;
    }

    /**
     * Keeps why an order never reached Sign.net when its server's record cannot be used, so the dashboard lists it.
     *
     * @param array<string, mixed> $params
     *
     * @throws OrphanedLinkException
     */
    private static function recordUnsentOrder(array $params, string $reason): void
    {
        $links = new ServiceRepository();
        $serviceId = (int) $params['serviceid'];
        $link = $links->forService($serviceId) ?? new ServiceLink($serviceId, (int) ($params['serverid'] ?? 0));
        if (!$link->isLive()) {
            $links->save($link->forNewPortal()->with(['approvedAt' => null, 'lastError' => $reason]));
        }
    }

    /**
     * Records that the portal a command was about is deleted, and says what can be done. Linking may find it of a
     * portal the service does not manage yet, which leaves the service as it was.
     *
     * @param array<string, mixed> $params
     */
    private static function portalGone(array $params, PrivateLabelGoneException $exception): string
    {
        $links = new ServiceRepository();
        $link = $links->find((int) ($params['serviceid'] ?? 0));
        if ($link === null || !$link->isLive()) {
            return ErrorText::describe($exception);
        }
        (new PortalDeletion($links))->record($link, (int) ($params['userid'] ?? 0));

        return PortalDeletion::MESSAGE;
    }

    /**
     * The service's link, and its portal as Sign.net reports it: nothing to read for a service without one, or
     * whose portal was deleted. The link keeps what it learns of the portal's domain.
     *
     * @param array<string, mixed> $params
     *
     * @return array{ServiceLink|null, PrivateLabel|null, string|null} The link, the portal, and why the portal
     *     could not be read.
     *
     * @throws OrphanedLinkException
     */
    private static function portal(array $params, Patience $patience): array
    {
        $links = new ServiceRepository();
        $link = $links->forService((int) $params['serviceid']);
        if ($link === null || !$link->isLive()) {
            return [$link, null, null];
        }
        try {
            $client = ClientFactory::fromParams($params, $patience);
            $label = PortalCache::ofServer($params)->get($client, (string) $link->tenantId);
            self::storeDomain($links, $link, $label);

            return [$link, $label, null];
        } catch (PrivateLabelGoneException) {
            return [(new PortalDeletion($links))->record($link, (int) ($params['userid'] ?? 0)), null, null];
        } catch (PortalUnavailableException $exception) {
            return [$link, null, $exception->getMessage()];
        } catch (ApiException | \InvalidArgumentException $exception) {
            return [$link, null, ErrorText::describe($exception)];
        }
    }

    /**
     * What the portal used of the package it holds now; null when that has not been read yet.
     */
    private static function usage(?PrivateLabel $label): ?UsageReading
    {
        return $label === null ? null : (new UsageRepository())->find($label->tenantId)
            ?->reading->withPackage($label->package);
    }

    /**
     * The page is shown whether or not this can be saved: the next one tries again.
     */
    private static function storeDomain(ServiceRepository $links, ServiceLink $link, PrivateLabel $label): void
    {
        $domain = DomainState::furthest($link->domainSetup, $label->domainSetup);
        try {
            $links->saveChanges($link, $link->with(['domainSetup' => $domain]));
        } catch (\Throwable $exception) {
            self::logFailure('SaveDomainSetup', $link->serviceId, $exception);
        }
    }

    /**
     * @param array<string, mixed> $params
     */
    private static function customActions(array $params, Patience $patience): CustomActions
    {
        return new CustomActions(
            ClientFactory::fromParams($params, $patience),
            new ServiceRepository(),
            PortalCache::ofServer($params),
        );
    }

    /**
     * @param array<string, mixed> $params
     */
    private static function provisioning(array $params): ProvisionService
    {
        return new ProvisionService(
            ClientFactory::fromParams($params),
            new ServiceRepository(),
            Settings::load(),
            ClientFactory::sleeper(),
        );
    }

    /**
     * @param array<string, mixed> $params
     */
    private static function lifecycle(array $params): LifecycleService
    {
        return new LifecycleService(ClientFactory::fromParams($params), new ServiceRepository());
    }

    /**
     * The product page's loader runs with the product's server when it has one, and otherwise with
     * the one the addon's pages use.
     *
     * @param array<string, mixed> $params
     */
    private static function catalogueClient(array $params): ResellerClient
    {
        if (trim((string) ($params['serverhostname'] ?? '')) !== '') {
            return ClientFactory::fromParams($params, Patience::Page);
        }
        $serverId = SignNetServers::forPages(Settings::load());
        if ($serverId === null) {
            throw new \InvalidArgumentException(
                'Add a Sign.net server first (System Settings > Servers), with the API host as Hostname and the '
                . 'snk_ key as Password.',
            );
        }

        return ClientFactory::fromServerId($serverId, Patience::Page);
    }
}
