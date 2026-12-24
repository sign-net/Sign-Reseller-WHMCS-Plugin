<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Internal;

/**
 * A form that carries files (multipart/form-data).
 *
 * @internal
 */
final class MultipartForm
{
    private readonly string $boundary;
    private string $parts = '';

    public function __construct()
    {
        $this->boundary = 'signnet-' . bin2hex(random_bytes(16));
    }

    public function addField(string $name, string $value): void
    {
        $this->add(sprintf('name="%s"', $name), [], $value);
    }

    public function addFile(string $name, string $contents, string $mimeType): void
    {
        $this->add(sprintf('name="%1$s"; filename="%1$s"', $name), ['Content-Type: ' . $mimeType], $contents);
    }

    public function contentType(): string
    {
        return 'multipart/form-data; boundary=' . $this->boundary;
    }

    public function body(): string
    {
        return $this->parts . '--' . $this->boundary . "--\r\n";
    }

    /**
     * @param list<string> $headers
     */
    private function add(string $disposition, array $headers, string $contents): void
    {
        $this->parts .= implode("\r\n", [
            '--' . $this->boundary,
            'Content-Disposition: form-data; ' . $disposition,
            ...$headers,
            '',
            $contents,
            '',
        ]);
    }
}
