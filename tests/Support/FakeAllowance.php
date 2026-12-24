<?php

declare(strict_types=1);

namespace SignNet\Tests\Support;

use SignNet\ResellerApi\Http\Request;
use SignNet\ResellerApi\Http\Response;
use SignNet\ResellerApi\Http\Transport;
use SignNet\Tests\Support\SignNetResponses as R;
use SignNet\Tests\Unit\ResellerApi\ApiFixtures;

/**
 * Sign.net's side of one portal's package and add-ons, counting the reseller's allowance as Sign.net does:
 * what is left is the plan less everything allocated, less what anyone used past what they hold. An
 * allocation larger than that is not written but asked about, with a key bound to how far over it is.
 */
final class FakeAllowance implements Transport
{
    /** @var list<Request> */
    public array $requests = [];

    /**
     * Given each call ("METHOD /path") and what answers it, answers instead: to refuse one, to lose the answer of
     * one that was carried out, or to change something just before it.
     *
     * @var (\Closure(string, \Closure(): Response): Response)|null
     */
    public ?\Closure $intercept = null;

    /** @var array<string, array{addonId: string, quantity: int, granted: array<string, int>}> By attachment id. */
    private array $attached = [];

    /** @var array<string, int> What the portal's package gave it, by item code. */
    private array $given = [];

    private int $attachments = 0;

    /** @var list<string> Ids of archived add-ons. */
    private array $archived = [];

    /**
     * @param array<string, int> $spare By item code, what everyone but the portal leaves of the reseller's plan;
     *     below zero when they are past it already.
     * @param array<string, int> $used By item code, what the portal used in the cycle.
     * @param array<string, array<string, int>> $packages Package id => what it gives, by item code.
     * @param array<string, array<string, int>> $addons Add-on id (its code too) => what one unit gives.
     * @param string|null $packageId The package the portal holds.
     * @param array<string, int> $holds Add-on id => quantity the portal holds.
     */
    public function __construct(
        private array $spare,
        private array $used,
        private array $packages,
        private readonly array $addons,
        private ?string $packageId,
        array $holds = [],
    ) {
        $this->given = $packageId === null ? [] : $packages[$packageId];
        foreach ($holds as $addonId => $quantity) {
            $this->attach($addonId, $quantity);
        }
    }

    public function send(Request $request): Response
    {
        $this->requests[] = $request;
        $call = $request->method . ' ' . $request->target();
        $answer = fn (): Response => $this->answer($call, $request);

        return $this->intercept === null ? $answer() : ($this->intercept)($call, $answer);
    }

    private function answer(string $call, Request $request): Response
    {
        /** @var array<string, mixed> $body */
        $body = json_decode($request->body ?? '[]', true, 512, JSON_THROW_ON_ERROR);
        $package = R::LABEL . '/package';

        return match (true) {
            $call === R::TOKEN_CALL => self::json([
                'access_token' => 'minted.jwt.token',
                'token_type' => 'Bearer',
                'expires_in' => 3600,
                'scope' => 'reseller:read reseller:provision reseller:packages',
            ]),
            $call === R::DASHBOARD_CALL => self::ok(R::dashboard()),
            $call === R::QUOTA_CALL => self::ok($this->quota()),
            $call === R::ADDONS_CALL => self::ok(ApiFixtures::page('addons', $this->addonRows())),
            $call === R::packageCall() => self::ok(
                R::package((string) $body['id'], $this->packages[(string) $body['id']]),
            ),
            $call === R::addonCall() => self::ok(
                R::addon((string) $body['id'], (string) $body['id'], $this->addons[(string) $body['id']]),
            ),
            $call === 'GET ' . $package => self::ok($this->assignment()),
            $call === 'DELETE ' . $package => $this->unassign(),
            $call === 'POST ' . $package => $this->assign(
                (string) $body['packageId'],
                $body['confirmationKey'] ?? null,
            ),
            $call === 'POST ' . $package . '/addons' => $this->allocate(
                self::times($this->addons[(string) $body['addonId']], (int) $body['quantity']),
                $body['confirmationKey'] ?? null,
                fn (): array => R::attached($this->attach((string) $body['addonId'], (int) $body['quantity'])),
            ),
            str_starts_with($call, 'DELETE ' . $package . '/addons/') => $this->detach(basename($request->target())),
            default => throw new \LogicException('The fake allowance does not know ' . $call),
        };
    }

    /**
     * @return list<string> "METHOD /path" of every call that changes what the portal holds, answered or not.
     */
    public function changes(): array
    {
        return array_values(array_filter(
            array_map(
                static fn (Request $request): string => $request->method . ' ' . $request->target(),
                $this->requests,
            ),
            static fn (string $call): bool => preg_match('#^(POST|DELETE) .*/package(/addons.*)?$#D', $call) === 1,
        ));
    }

    /**
     * What everything the portal holds gives it, by item code.
     *
     * @return array<string, int>
     */
    public function held(): array
    {
        $held = $this->given;
        foreach ($this->attached as $addon) {
            foreach ($addon['granted'] as $itemCode => $quantity) {
                $held[$itemCode] = ($held[$itemCode] ?? 0) + $quantity;
            }
        }

        return $held;
    }

    /**
     * @return array{string|null, array<string, int>} The package the portal holds, and its add-ons by id.
     */
    public function plan(): array
    {
        $addons = [];
        foreach ($this->attached as $addon) {
            $addons[$addon['addonId']] = $addon['quantity'];
        }
        ksort($addons);

        return [$this->packageId, $addons];
    }

    /**
     * How far past the reseller's plan it would be with the portal on this plan, by item code: the bill counts
     * the greater of what a portal holds and what it used. Items the change takes no more of are left out.
     *
     * @param array<string, int> $addons Add-on id => quantity.
     *
     * @return array<string, int>
     */
    public function excessOf(string $packageId, array $addons): array
    {
        $planned = $this->packages[$packageId];
        foreach ($addons as $addonId => $quantity) {
            foreach (self::times($this->addons[$addonId], $quantity) as $itemCode => $granted) {
                $planned[$itemCode] = ($planned[$itemCode] ?? 0) + $granted;
            }
        }
        $excess = [];
        foreach ($this->spare as $itemCode => $spare) {
            $used = $this->used[$itemCode] ?? 0;
            $counted = max($planned[$itemCode] ?? 0, $used);
            if ($counted > $spare && $counted > max($this->held()[$itemCode] ?? 0, $used)) {
                $excess[$itemCode] = $counted - max(0, $spare);
            }
        }
        ksort($excess);

        return $excess;
    }

    /**
     * The reseller changes what a package gives; a portal that holds it keeps what it was given.
     *
     * @param array<string, int> $quantities
     */
    public function changePackage(string $packageId, array $quantities): void
    {
        $this->packages[$packageId] = $quantities;
    }

    public function archive(string $addonId): void
    {
        $this->archived[] = $addonId;
    }

    /** The portal has now used this much in the cycle. */
    public function use(string $itemCode, int $quantity): void
    {
        $this->used[$itemCode] = $quantity;
    }

    /** Someone else takes, or gives back when negative, some of what is left. */
    public function takeElsewhere(string $itemCode, int $quantity): void
    {
        $this->spare[$itemCode] -= $quantity;
    }

    private function assign(string $packageId, mixed $key): Response
    {
        if ($this->packageId !== null) {
            return self::refused('ALREADY_ASSIGNED');
        }

        return $this->allocate($this->packages[$packageId], $key, function () use ($packageId): array {
            $this->packageId = $packageId;
            $this->given = $this->packages[$packageId];

            return R::assigned();
        });
    }

    private function unassign(): Response
    {
        if ($this->packageId === null) {
            return self::refused('NOT_ASSIGNED');
        }
        $this->packageId = null;
        $this->given = [];
        $this->attached = [];

        return self::ok(['status' => 'unassigned']);
    }

    private function detach(string $attachmentId): Response
    {
        if (!isset($this->attached[$attachmentId])) {
            return self::refused('ADDON_NOT_FOUND');
        }
        unset($this->attached[$attachmentId]);

        return self::ok(['status' => 'removed']);
    }

    private function attach(string $addonId, int $quantity): string
    {
        $attachmentId = 'sa-' . ++$this->attachments;
        $this->attached[$attachmentId] = [
            'addonId' => $addonId,
            'quantity' => $quantity,
            'granted' => self::times($this->addons[$addonId], $quantity),
        ];

        return $attachmentId;
    }

    /**
     * @param array<string, int> $quantities
     * @param \Closure(): array<string, mixed> $write
     */
    private function allocate(array $quantities, mixed $key, \Closure $write): Response
    {
        $warnings = [];
        foreach ($quantities as $itemCode => $quantity) {
            $remaining = max(0, $this->left($itemCode));
            if ($quantity > $remaining) {
                $warnings[] = [
                    'itemCode' => $itemCode,
                    'requested' => $quantity,
                    'remaining' => $remaining,
                    'excess' => $quantity - $remaining,
                ];
            }
        }
        $expected = json_encode([$quantities, $warnings], JSON_THROW_ON_ERROR);

        return $warnings === [] || $key === $expected
            ? self::ok($write())
            : self::ok(R::confirmationRequired($expected, $warnings));
    }

    /** What is left of an item, below zero when the reseller is past the plan. */
    private function left(string $itemCode): int
    {
        return $this->spare[$itemCode] - max($this->held()[$itemCode] ?? 0, $this->used[$itemCode] ?? 0);
    }

    /**
     * @return array<string, mixed>
     */
    private function quota(): array
    {
        $left = array_map(fn (string $itemCode): int => $this->left($itemCode), array_keys($this->spare));
        $quota = R::quota(
            array_combine(array_keys($this->spare), array_map(static fn (int $qty): int => max(0, $qty), $left)),
            $this->used,
        );
        foreach ($left as $index => $quantity) {
            $quota['items'][$index]['overAllocatedBy'] = max(0, -$quantity);
        }

        return $quota;
    }

    /**
     * @return array<string, mixed>
     */
    private function assignment(): array
    {
        if ($this->packageId === null) {
            return R::assignment(null);
        }
        $addons = [];
        foreach ($this->attached as $attachmentId => $addon) {
            $addons[] = [
                'addonId' => $addon['addonId'],
                'code' => $addon['addonId'],
                'quantity' => $addon['quantity'],
                'subscriptionAddonId' => $attachmentId,
            ];
        }
        $answer = R::assignment($this->packageId, $addons);
        $answer['assignment']['allocated'] = $this->held();

        return $answer;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function addonRows(): array
    {
        return array_map(
            fn (string $addonId): array => [
                'id' => $addonId,
                'code' => $addonId,
                'isActive' => !in_array($addonId, $this->archived, true),
            ] + ApiFixtures::addonSummary(),
            array_keys($this->addons),
        );
    }

    /**
     * @param array<string, int> $quantities
     *
     * @return array<string, int>
     */
    private static function times(array $quantities, int $factor): array
    {
        return array_map(static fn (int $quantity): int => $quantity * $factor, $quantities);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function ok(array $data): Response
    {
        return self::json(['status' => 'OK', 'data' => $data]);
    }

    private static function refused(string $code): Response
    {
        return self::json(['status' => 'Err', 'error' => ['code' => $code, 'message' => 'Refused.']], 400);
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function json(array $body, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    }
}
