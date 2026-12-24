<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Customer;

use SignNet\Whmcs\Support\Submitted;

/**
 * A request for a service's page in the client area: which of the plugin's own pages it asks for, and the form and
 * files it submits.
 */
final class CustomerRequest
{
    /** The query parameter that names the page. */
    private const PAGE = 'customAction';

    /**
     * @param array<mixed> $query The query string ($_GET).
     * @param array<mixed> $form The submitted form ($_POST).
     * @param array<mixed> $files What PHP says of the uploaded files ($_FILES).
     */
    public function __construct(
        private readonly string $method,
        private readonly array $query,
        public readonly array $form,
        public readonly array $files = [],
    ) {
    }

    public static function current(): self
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? '';

        return new self(is_string($method) ? $method : '', $_GET, $_POST, $_FILES);
    }

    public static function url(int $serviceId, string $page = ''): string
    {
        return 'clientarea.php?' . http_build_query(
            ['action' => 'productdetails', 'id' => $serviceId] + ($page === '' ? [] : [self::PAGE => $page]),
        );
    }

    public function page(): string
    {
        return Submitted::text($this->query, self::PAGE);
    }

    public function isPost(): bool
    {
        return strtoupper($this->method) === 'POST';
    }

    /**
     * PHP drops all of a request larger than it is set to take (post_max_size).
     */
    public function wasTooLarge(): bool
    {
        return $this->isPost() && $this->form === [] && $this->files === [];
    }

    /**
     * Whether the form carries the token WHMCS gave this session's own pages, which another site cannot know.
     */
    public function isFromThisSession(): bool
    {
        $token = $this->form['token'] ?? null;
        $expected = generate_token('plain');

        return is_string($token) && $expected !== '' && hash_equals($expected, $token);
    }
}
