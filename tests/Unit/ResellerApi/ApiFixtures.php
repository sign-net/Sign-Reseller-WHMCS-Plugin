<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\ResellerApi;

/**
 * The data of console answers, shaped as the backend sends them inside {"status": "OK", "data": ...}.
 */
final class ApiFixtures
{
    public const TENANT_ID = '0f1e2d3c4b5a69788796a5b4c3d2e1f0';
    public const RESELLER_ID = 'c4d3e2f1a0b9584736251403f2e1d0c9';
    public const CREATED_AT = 1_758_000_000_000;

    /** The reseller's primary host, which addresses its console endpoints. */
    public const SLUG = 'reseller.sign.test';

    /** Sign.net's own domain on this server. */
    public const BASE_HOST = 'sign.test';

    private const POINTS_MOVEMENTS = [
        'Opening',
        'Grant',
        'Transfer',
        'Return',
        'Consume',
        'Release',
        'Overage',
        'Revoke',
        'Adjust',
        'Expire',
    ];

    /**
     * GET /console/dashboard, as a key sees it.
     *
     * @return array<string, mixed>
     */
    public static function dashboard(string $slug = self::SLUG): array
    {
        return [
            'totalDomains' => 1,
            'totalUsers' => 3,
            'domains' => [['domain' => 'sign.acme.test', 'companyName' => 'Acme Sign', 'userCount' => 3]],
            'isReseller' => true,
            'slug' => $slug,
            'supportEmail' => null,
            'supportUrl' => null,
            'baseHost' => self::BASE_HOST,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function domainSetup(): array
    {
        return [
            'attached' => true,
            'verified' => false,
            'records' => [['type' => 'CNAME', 'name' => 'sign.acme.test', 'value' => 'cname.vercel-dns.com']],
            'note' => 'Point DNS at the hosting platform.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function assignment(): array
    {
        return [
            'id' => 'asg-1',
            'packageId' => 'pkg-1',
            'packageCode' => 'STARTER',
            'packageName' => 'Starter',
            'currency' => 'USD',
            'assignedAt' => self::CREATED_AT,
            'addons' => [
                [
                    'subscriptionAddonId' => 'sa-1',
                    'addonId' => 'add-1',
                    'code' => 'SEATS5',
                    'name' => '5 seats',
                    'quantity' => 2,
                ],
            ],
            'allocated' => ['documents' => 500, 'seats' => 20, 'templates' => 25, 'notarizations' => 0],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function privateLabel(): array
    {
        return [
            'tenantId' => self::TENANT_ID,
            'primaryHost' => 'sign.acme.test',
            'customDomain' => null,
            'createdAt' => self::CREATED_AT,
            'status' => 'Suspended',
            'suspendedAt' => self::CREATED_AT + 1000,
            'suspendedBy' => 'Reseller',
            'suspendReason' => 'Unpaid invoice',
            'owner' => [
                'userId' => 'u-owner',
                'email' => 'owner@acme.test',
                'firstName' => 'Ann',
                'lastName' => 'Lee',
            ],
            'memberCount' => 3,
            'assignment' => self::assignment(),
            'domainSetup' => self::domainSetup(),
            'branding' => [
                'logoUploadedAt' => self::CREATED_AT + 2000,
                'loginLogoUploadedAt' => self::CREATED_AT + 2000,
                'colorsSetAt' => null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function suspensionState(): array
    {
        return [
            'tenantId' => self::TENANT_ID,
            'status' => 'Suspended',
            'suspendedAt' => self::CREATED_AT,
            'suspendedBy' => 'Platform',
            'suspendReason' => null,
        ];
    }

    /**
     * What adding people answers.
     *
     * @param array<string, string> $outcomes Email address => what became of them, or, in capitals, why they could
     *     not be added.
     *
     * @return array<string, mixed>
     */
    public static function addedPeople(array $outcomes): array
    {
        $results = [];
        foreach ($outcomes as $email => $outcome) {
            $isProblem = $outcome === strtoupper($outcome);
            $results[] = [
                'email' => $email,
                'outcome' => $isProblem ? null : $outcome,
                'problem' => $isProblem ? $outcome : null,
                'isAdmin' => $outcome === 'made_admin',
                'emailed' => in_array($outcome, ['created', 'promoted'], true),
                'userId' => null,
            ];
        }

        return ['domain' => 'sign.acme.test', 'dryRun' => false, 'results' => $results, 'summary' => []];
    }

    /**
     * A row of a private label's members.
     *
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    public static function user(array $changes = []): array
    {
        return $changes + [
            'id' => 'u-1',
            'firstName' => 'Bo',
            'lastName' => 'Chan',
            'email' => 'member@acme.test',
            'status' => 'Active',
            'role' => 'member',
            'isOwner' => false,
            'createdAt' => self::CREATED_AT,
        ];
    }

    /**
     * A row of the package catalogue's search.
     *
     * @return array<string, mixed>
     */
    public static function packageSummary(): array
    {
        return [
            'id' => 'pkg-1',
            'code' => 'STARTER',
            'name' => 'Starter',
            'currency' => 'USD',
            'billingCycle' => 'Monthly',
            'basePriceMinor' => 1900,
            'isActive' => true,
            'createdAt' => self::CREATED_AT,
            'updatedAt' => self::CREATED_AT + 5,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function package(): array
    {
        return [
            'billingPackage' => ['description' => 'For small teams'] + self::packageSummary(),
            'items' => [
                [
                    'id' => 'pi-1',
                    'packageId' => 'pkg-1',
                    'itemCode' => 'seats',
                    'includedQty' => 10,
                    'overageBundleSize' => 5,
                    'overageBundlePriceMinor' => 900,
                ],
            ],
            'assignedCount' => 4,
        ];
    }

    /**
     * A row of the add-on catalogue's search.
     *
     * @return array<string, mixed>
     */
    public static function addonSummary(): array
    {
        return [
            'id' => 'add-1',
            'code' => 'SEATS5',
            'name' => '5 seats',
            'currency' => 'USD',
            'priceMinor' => 500,
            'billingCycle' => 'Monthly',
            'isActive' => true,
            'createdAt' => self::CREATED_AT,
            'updatedAt' => self::CREATED_AT,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function addon(): array
    {
        return [
            'addon' => ['description' => 'Five more seats'] + self::addonSummary(),
            'items' => [['id' => 'ai-1', 'addonId' => 'add-1', 'itemCode' => 'seats', 'grantedQty' => 5]],
            'areGrantsLocked' => true,
            'activeAttachments' => 2,
        ];
    }

    /**
     * One page of a catalogue search holding every row.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return array<string, mixed>
     */
    public static function page(string $listKey, array $rows): array
    {
        return [$listKey => $rows, 'total' => count($rows), 'page' => 1, 'pageSize' => 100];
    }

    /**
     * @return array<string, mixed>
     */
    public static function quotaWithPlan(): array
    {
        return [
            'subscription' => ['packageName' => 'Reseller Pro', 'billingCycle' => 'Monthly'],
            'window' => ['from' => self::CREATED_AT, 'to' => self::CREATED_AT + 2_592_000_000],
            'items' => [
                [
                    'itemCode' => 'seats',
                    'includedQty' => 50,
                    'allocatedNow' => 30,
                    'used' => 12,
                    'ownUsed' => 2,
                    'labelsBeyondAllocation' => 0,
                    'remaining' => 18,
                    'overAllocatedBy' => 0,
                    'overageBundleSize' => 5,
                ],
            ],
            'byPrivateLabel' => [
                [
                    'tenantId' => self::TENANT_ID,
                    'primaryHost' => 'sign.acme.test',
                    'allocatedInPeriod' => ['documents' => 500, 'seats' => 10, 'templates' => 25, 'notarizations' => 0],
                    'actual' => ['documents' => 640, 'seats' => 4, 'templates' => 2, 'notarizations' => 0],
                    'billed' => ['documents' => 640, 'seats' => 10, 'templates' => 25, 'notarizations' => 0],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function quotaWithoutPlan(): array
    {
        return ['subscription' => null, 'window' => null, 'items' => [], 'byPrivateLabel' => []];
    }

    /**
     * A page of the private labels' use this cycle, holding one of $total.
     *
     * @return array<string, mixed>
     */
    public static function utilisation(string $tenantId = self::TENANT_ID, int $total = 1): array
    {
        return [
            'cycle' => ['start' => self::CREATED_AT, 'end' => self::CREATED_AT + 2_592_000_000],
            'page' => 1,
            'pageSize' => 100,
            'total' => $total,
            'privateLabels' => [
                [
                    'tenantId' => $tenantId,
                    'primaryHost' => 'sign.acme.test',
                    'allocated' => ['documents' => 500, 'seats' => 10, 'templates' => 25, 'notarizations' => 0],
                    'used' => ['documents' => 640, 'seats' => 4, 'templates' => 2, 'notarizations' => 7],
                    'carried' => ['documents' => 20, 'notarizations' => 0],
                ],
            ],
        ];
    }

    /**
     * @param list<array<string, mixed>> $resellerBuckets
     * @param list<array<string, mixed>> $labelBuckets
     *
     * @return array<string, mixed>
     */
    public static function points(array $resellerBuckets, array $labelBuckets = []): array
    {
        return [
            'reseller' => [
                'tenantId' => self::RESELLER_ID,
                'primaryHost' => self::SLUG,
                'hasPool' => $resellerBuckets !== [],
                'drawsFrom' => null,
                'buckets' => $resellerBuckets,
            ],
            'cycle' => ['start' => self::CREATED_AT, 'end' => null],
            'rates' => ['documents' => 10, 'seats' => 100, 'templates' => 50, 'notarizations' => 20],
            'privateLabels' => [
                [
                    'tenantId' => self::TENANT_ID,
                    'primaryHost' => 'sign.acme.test',
                    'hasPool' => $labelBuckets !== [],
                    'drawsFrom' => $labelBuckets === [] ? self::RESELLER_ID : null,
                    'buckets' => $labelBuckets,
                ],
            ],
        ];
    }

    /**
     * @param array<string, int> $activity
     * @param array{units: int, at: int}|null $nextLapse
     *
     * @return array<string, mixed>
     */
    public static function pointsBucket(
        string $itemCode,
        int $units,
        array $activity = [],
        ?int $carried = null,
        ?array $nextLapse = null,
    ): array {
        return [
            'itemCode' => $itemCode,
            'units' => $units,
            'pointsPerUnit' => 10,
            'points' => $units * 10,
            'activity' => $activity + array_fill_keys(self::POINTS_MOVEMENTS, 0),
            'carried' => $carried,
            'nextLapse' => $nextLapse,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function usage(): array
    {
        return [
            'period' => '2026-07',
            'total' => ['documents' => 12, 'notarizations' => 0, 'points' => 3400, 'seats' => 7, 'templates' => 3],
            'privateLabels' => [
                [
                    'tenantId' => self::TENANT_ID,
                    'primaryHost' => 'sign.acme.test',
                    'metrics' => [
                        'documents' => 12,
                        'templates' => 3,
                        'seats' => 7,
                        'notarizations' => 0,
                        'points' => 3400,
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed>|null $package
     *
     * @return array<string, mixed>
     */
    public static function provisionResult(?array $package = null): array
    {
        $result = [
            'tenantId' => self::TENANT_ID,
            'ownerUserId' => 'u-owner',
            'ownerEmailed' => true,
            'domainSetup' => self::domainSetup(),
        ];

        return $package === null ? $result : $result + ['package' => $package];
    }

    /**
     * How a portal looks: Sign.net's colours, but for what $colors changes, and no colour of its own for the footer.
     *
     * @param array<string, string> $colors
     *
     * @return array<string, mixed>
     */
    public static function branding(array $colors = [], string $host = 'sign.acme.test'): array
    {
        return [
            'branding' => [
                'appName' => 'Acme Sign',
                'logo' => 'https://static.example.test/' . $host . '/logo.png',
                'loginLogo' => 'https://static.example.test/' . $host . '/bannerLogo.png',
                'footerLogo' => 'https://static.example.test/' . $host . '/logo.png',
                'logoAlt' => 'Acme Sign',
                'copyrightHolder' => 'Acme Sign',
            ],
            'colors' => $colors + [
                'primary' => '#1976d2',
                'primaryForeground' => '#ffffff',
                'accent' => '#f5f5f5',
                'accentForeground' => '#1a1a2e',
                'appBarBackground' => '#1976d2',
            ],
            'features' => ['stamps' => true],
        ];
    }
}
