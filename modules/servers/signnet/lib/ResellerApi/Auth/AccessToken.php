<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Auth;

final class AccessToken
{
    public const DEFAULT_REFRESH_MARGIN_SECONDS = 300;

    /**
     * @param list<string> $scopes
     * @param int $expiresAt Unix time in seconds.
     * @param string|null $slug The reseller's console slug, once learnt; it belongs to the key, so
     *     it is kept with the key's token to spare every process the lookup.
     * @param string|null $baseHost Sign.net's own domain, learnt with the slug: no portal is given an address
     *     on it. Null until then, and when Sign.net did not say.
     * @param string|null $uploadUrl The origin Sign.net takes files at, learnt with the slug. Null until then,
     *     and when it named none: files go to the API's own address.
     */
    public function __construct(
        #[\SensitiveParameter]
        public readonly string $token,
        public readonly array $scopes,
        public readonly int $expiresAt,
        public readonly ?string $slug = null,
        public readonly ?string $baseHost = null,
        public readonly ?string $uploadUrl = null,
    ) {
    }

    public function withConsole(string $slug, ?string $baseHost, ?string $uploadUrl): self
    {
        return new self($this->token, $this->scopes, $this->expiresAt, $slug, $baseHost, $uploadUrl);
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }

    /**
     * Whether the token stays valid for more than $marginSeconds after $now.
     */
    public function isUsable(int $now, int $marginSeconds = self::DEFAULT_REFRESH_MARGIN_SECONDS): bool
    {
        return $now < $this->expiresAt - $marginSeconds;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'token' => '****',
            'scopes' => $this->scopes,
            'expiresAt' => $this->expiresAt,
            'slug' => $this->slug,
            'baseHost' => $this->baseHost,
            'uploadUrl' => $this->uploadUrl,
        ];
    }
}
