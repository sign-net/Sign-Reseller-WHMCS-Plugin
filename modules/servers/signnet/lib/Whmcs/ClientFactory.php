<?php

declare(strict_types=1);

namespace SignNet\Whmcs;

use SignNet\ResellerApi\Auth\ApiKey;
use SignNet\ResellerApi\ClientConfig;
use SignNet\ResellerApi\Http\CurlTransport;
use SignNet\ResellerApi\Http\Transport;
use SignNet\ResellerApi\ResellerClient;
use SignNet\ResellerApi\Support\Sleeper;
use SignNet\ResellerApi\Support\SystemSleeper;
use SignNet\Whmcs\Db\DbTokenStore;
use SignNet\Whmcs\Db\Rows;
use SignNet\Whmcs\Support\LoggingTransport;
use WHMCS\Database\Capsule;

/**
 * Builds the API client for a WHMCS server record: Hostname is the Sign.net API host and
 * Password the snk_ API key.
 */
final class ClientFactory
{
    private static ?Transport $testTransport = null;
    private static ?Sleeper $testSleeper = null;

    /**
     * @param array<string, mixed> $params WHMCS module parameters.
     * @param string $uploadUrl Where files are uploaded; blank for the server's own address.
     *
     * @throws \InvalidArgumentException When the server record holds no usable URL or key.
     */
    public static function fromParams(
        array $params,
        Patience $patience = Patience::Command,
        string $uploadUrl = '',
    ): ResellerClient {
        return self::create(
            self::baseUrl(
                (string) ($params['serverhostname'] ?? ''),
                self::isOn($params['serversecure'] ?? false),
                (string) ($params['serverport'] ?? ''),
            ),
            (string) ($params['serverpassword'] ?? ''),
            $patience,
            $uploadUrl,
        );
    }

    /**
     * @param string $uploadUrl Where files are uploaded; blank for the server's own address.
     *
     * @throws \InvalidArgumentException When there is no such Sign.net server or it is unusable.
     */
    public static function fromServerId(
        int $serverId,
        Patience $patience = Patience::Command,
        string $uploadUrl = '',
    ): ResellerClient {
        $server = Rows::first(Capsule::table('tblservers')->where('id', $serverId)->where('type', Version::MODULE));
        if ($server === null) {
            throw new \InvalidArgumentException(sprintf('There is no Sign.net server #%d.', $serverId));
        }

        return self::create(
            self::baseUrl((string) $server['hostname'], self::isOn($server['secure']), (string) $server['port']),
            decrypt((string) $server['password']),
            $patience,
            $uploadUrl,
        );
    }

    /**
     * Makes every client built afterwards use these instead of the network. Tests only.
     *
     * @internal
     */
    public static function useTestDoubles(?Transport $transport, ?Sleeper $sleeper = null): void
    {
        self::$testTransport = $transport;
        self::$testSleeper = $sleeper;
    }

    /**
     * What the plugin waits with between calls to Sign.net.
     */
    public static function sleeper(): Sleeper
    {
        return self::$testSleeper ?? new SystemSleeper();
    }

    private static function create(
        string $baseUrl,
        string $apiKey,
        Patience $patience,
        string $uploadUrl,
    ): ResellerClient {
        if (trim($apiKey) === '') {
            throw new \InvalidArgumentException(
                'The Sign.net server has no API key: enter the snk_ key in its Password field.',
            );
        }
        $key = ApiKey::parse($apiKey);
        try {
            $config = new ClientConfig(
                $baseUrl,
                $key,
                'SignNet-WHMCS/' . Version::PLUGIN,
                $patience->connectTimeout(),
                $patience->timeout(),
                retriesTimeouts: $patience->retriesTimeouts(),
                uploadBaseUrl: $uploadUrl,
            );
        } catch (\InvalidArgumentException $refused) {
            // Over plain http the address is refused; the server record says nothing of a URL's scheme.
            if (str_starts_with($baseUrl, 'http://')) {
                throw new \InvalidArgumentException(
                    'Sign.net\'s API is reached over https: tick the server\'s Secure setting, and enter its Hostname '
                        . 'without http://.',
                    0,
                    $refused,
                );
            }
            throw $refused;
        }

        return new ResellerClient(
            $config,
            new LoggingTransport(self::$testTransport ?? new CurlTransport(), $key),
            new DbTokenStore($patience->tokenTimeout()),
            null,
            self::sleeper(),
        );
    }

    /**
     * Accepts a bare host ("api-app.sign.net") or a URL someone pasted; an explicit scheme wins
     * over the SSL checkbox, so a local backend can be reached over plain http.
     */
    private static function baseUrl(string $hostname, bool $secure, string $port): string
    {
        $hostname = trim($hostname);
        if ($hostname === '') {
            throw new \InvalidArgumentException('The Sign.net server has no hostname.');
        }
        if (!str_contains($hostname, '://')) {
            $hostname = ($secure ? 'https' : 'http') . '://' . $hostname;
        }
        $port = trim($port);
        $parts = parse_url(rtrim($hostname, '/'));
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a usable Sign.net API address.', $hostname));
        }
        $defaultPort = strtolower($parts['scheme']) === 'https' ? '443' : '80';
        $explicitPort = isset($parts['port']) ? (string) $parts['port'] : $port;

        return $parts['scheme'] . '://' . $parts['host']
            . ($explicitPort !== '' && $explicitPort !== $defaultPort ? ':' . $explicitPort : '');
    }

    private static function isOn(mixed $value): bool
    {
        return $value === true || $value === 1 || in_array($value, ['on', '1', 'true', 'yes'], true);
    }
}
