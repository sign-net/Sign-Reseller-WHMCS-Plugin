<?php

declare(strict_types=1);

namespace SignNet\Whmcs\People;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Exception\NotFoundException;
use SignNet\ResellerApi\Model\AddedPeople;
use SignNet\ResellerApi\Model\NewPerson;
use SignNet\ResellerApi\Model\PortalUser;
use SignNet\ResellerApi\ResellerClient;
use SignNet\Whmcs\Db\Cache;
use SignNet\Whmcs\Db\NamedLock;
use SignNet\Whmcs\Module\FailedRead;

/**
 * The people who have a seat on one portal. Their list is read at most once a minute, and again after a change, so
 * reloading a page does not spend the rate limits every order shares.
 */
final class PortalPeople
{
    private const LIST_TTL_SECONDS = 60;
    private const LOCK_WAIT_SECONDS = 10;

    /**
     * @param ResellerClient $reads For what the page shows, so with a page's patience.
     */
    public function __construct(
        private readonly ResellerClient $reads,
        private readonly ResellerClient $changes,
        private readonly string $tenantId,
        private readonly string $hostname,
    ) {
    }

    /**
     * @return list<PortalUser>
     *
     * @throws ApiException Also, until it is tried again, when a recent read failed.
     */
    public function all(): array
    {
        $kept = Cache::get($this->cacheKey());
        FailedRead::check($kept);

        return $kept === null ? $this->read() : array_map([PortalUser::class, 'fromArray'], array_values($kept));
    }

    /**
     * @throws PeopleException When there is no such person on the portal.
     * @throws ApiException
     */
    public function find(string $userId): PortalUser
    {
        foreach ($this->all() as $person) {
            if ($person->userId === $userId) {
                return $person;
            }
        }

        throw PeopleException::noSuchPerson();
    }

    /**
     * @param list<NewPerson> $people
     * @param int|null $seats How many people the portal may have in all; null leaves that to Sign.net.
     *
     * @throws PeopleException When the seats do not suffice, or someone else is adding people.
     * @throws ApiException
     */
    public function add(array $people, ?int $seats): AddedPeople
    {
        $added = NamedLock::run(
            'people:' . $this->tenantId,
            self::LOCK_WAIT_SECONDS,
            function () use ($people, $seats): AddedPeople {
                if ($seats !== null) {
                    $this->requireSeats($people, $seats);
                }

                return $this->changing(fn (): AddedPeople => $this->changes->addPeople($this->hostname, $people));
            },
        );

        return $added ?? throw PeopleException::busy();
    }

    /**
     * Checks that the people fit beside those the portal has now. Someone with a seat already needs no other.
     *
     * @param list<NewPerson> $people
     * @param int $seats How many people the portal may have in all.
     *
     * @throws PeopleException When they do not.
     * @throws ApiException
     */
    public function requireSeats(array $people, int $seats): void
    {
        $members = $this->read();
        $addresses = static fn (array $people): array => array_unique(array_map(
            static fn (NewPerson|PortalUser $person): string => strtolower($person->email),
            $people,
        ));
        $needed = count(array_diff($addresses($people), $addresses($members)));
        $free = max(0, $seats - count($members));
        if ($needed > $free) {
            throw PeopleException::notEnoughSeats($needed, $free);
        }
    }

    /**
     * @throws ApiException
     */
    public function remove(string $userId): void
    {
        $this->changing(fn () => $this->changes->removeUser($this->tenantId, $userId));
    }

    /**
     * Emails the person a new link to set a password.
     *
     * @throws ApiException
     */
    public function invite(string $userId): void
    {
        try {
            $this->changes->resendInvite($this->tenantId, $userId);
        } catch (NotFoundException $exception) {
            // Removed elsewhere since the list was read.
            Cache::forget($this->cacheKey());
            throw $exception;
        }
    }

    /**
     * Whatever comes of a change, what was read before it is out of date.
     *
     * @template T
     *
     * @param \Closure(): T $change
     *
     * @return T
     */
    private function changing(\Closure $change): mixed
    {
        try {
            return $change();
        } finally {
            Cache::forget($this->cacheKey());
        }
    }

    /**
     * @return list<PortalUser>
     */
    private function read(): array
    {
        try {
            $people = $this->reads->listUsers($this->tenantId);
        } catch (ApiException $exception) {
            FailedRead::keep($this->cacheKey(), $exception);
            throw $exception;
        }
        Cache::put($this->cacheKey(), array_map([self::class, 'toArray'], $people), self::LIST_TTL_SECONDS);

        return $people;
    }

    private function cacheKey(): string
    {
        return 'people:' . $this->tenantId;
    }

    /**
     * The person in the API's own format, which PortalUser reads back.
     *
     * @return array<string, string|int>
     */
    private static function toArray(PortalUser $person): array
    {
        return [
            'id' => $person->userId,
            'email' => $person->email,
            'firstName' => $person->firstName,
            'lastName' => $person->lastName,
            'role' => $person->role,
            'status' => $person->status,
            'createdAt' => $person->createdAt,
        ];
    }
}
