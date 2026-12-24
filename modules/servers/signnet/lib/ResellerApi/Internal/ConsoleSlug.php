<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Internal;

use SignNet\ResellerApi\Auth\AccessToken;
use SignNet\ResellerApi\Auth\TokenProvider;
use SignNet\ResellerApi\Exception\ApiException;

/**
 * The reseller's console slug: the host its /console/{slug}/reseller endpoints are addressed by.
 * A key can learn it only from GET /console/dashboard, so it is learnt once and kept with the
 * access token, as is what else the same answer names: Sign.net's own domain, and where it takes files.
 * A new token learns them again.
 *
 * @internal
 */
final class ConsoleSlug
{
    private const DASHBOARD_PATH = '/console/dashboard';
    private const HOST_LABEL = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';
    private const HOST_PATTERN = '/^(?=.{1,253}$)' . self::HOST_LABEL . '(?:\.' . self::HOST_LABEL . ')*$/D';

    public function __construct(
        private readonly AuthorizedSender $sender,
        private readonly TokenProvider $tokens,
        private readonly int $timeoutSeconds,
    ) {
    }

    /**
     * @throws ApiException A failure that is not a refusal is reported as never sent: the call that
     *     needed the slug did not leave, which is what provisioning has to know.
     */
    public function current(): string
    {
        $token = $this->token();

        return $token->slug ?? $this->learn()['slug'];
    }

    /**
     * The origin Sign.net takes files at; null when that is the API's own.
     *
     * @throws ApiException As current().
     */
    public function uploadUrl(): ?string
    {
        $token = $this->token();

        return $token->slug === null ? $this->learn()['uploadUrl'] : $token->uploadUrl;
    }

    /**
     * Learns the slug again, for a refusal that a renamed reseller host would explain.
     *
     * @return string|null The new slug; null when it is unchanged or cannot be learnt.
     */
    public function renamedFrom(string $used): ?string
    {
        try {
            $slug = $this->learn()['slug'];
        } catch (ApiException) {
            return null;
        }

        return $slug === $used ? null : $slug;
    }

    /**
     * @throws ApiException
     */
    private function token(): AccessToken
    {
        return BeforeSending::run('get an access token', fn (): AccessToken => $this->tokens->token());
    }

    /**
     * @return array{slug: string, baseHost: string|null, uploadUrl: string|null}
     *
     * @throws ApiException
     */
    private function learn(): array
    {
        $learnt = BeforeSending::run(
            'learn the reseller console address',
            fn (): array => $this->sender->send('GET', self::DASHBOARD_PATH, null, $this->timeoutSeconds)
                ->data(static fn (array $data): array => self::read($data)),
        );
        $this->tokens->rememberConsole($learnt['slug'], $learnt['baseHost'], $learnt['uploadUrl']);

        return $learnt;
    }

    /**
     * @param array<mixed> $data
     *
     * @return array{slug: string, baseHost: string|null, uploadUrl: string|null} The last two are null when the
     *     answer names none that can be used: most calls need neither.
     */
    private static function read(array $data): array
    {
        $slug = Payload::of($data)->stringOrNull('slug');
        if ($slug === null || !self::isHost($slug)) {
            throw InvalidPayloadException::forField('slug', "the reseller's host");
        }
        $baseHost = $data['baseHost'] ?? null;
        $uploadUrl = $data['uploadBaseUrl'] ?? null;

        return [
            'slug' => $slug,
            'baseHost' => is_string($baseHost) && self::isHost($baseHost) ? $baseHost : null,
            'uploadUrl' => is_string($uploadUrl) && self::isOrigin($uploadUrl) ? $uploadUrl : null,
        ];
    }

    /** Whether the access token may be sent there: an https address with nothing after its host. */
    private static function isOrigin(string $value): bool
    {
        return preg_match('~^https://([^/:?#@]+)(?::\d{1,5})?$~D', $value, $parts) === 1 && self::isHost($parts[1]);
    }

    private static function isHost(string $value): bool
    {
        return preg_match(self::HOST_PATTERN, $value) === 1;
    }
}
