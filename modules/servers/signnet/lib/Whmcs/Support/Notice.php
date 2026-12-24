<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Support;

/**
 * What a page says at its top about what was just done. The lines are plain text, which the page escapes.
 */
final class Notice
{
    private const SUCCESS = 'success';
    private const WARNING = 'warning';
    private const DANGER = 'danger';

    /**
     * @param string $level As Bootstrap names its alerts.
     * @param list<string> $lines
     */
    private function __construct(public readonly string $level, public readonly array $lines)
    {
    }

    public static function done(string ...$lines): self
    {
        return new self(self::SUCCESS, array_values($lines));
    }

    public static function partly(string ...$lines): self
    {
        return new self(self::WARNING, array_values($lines));
    }

    public static function notDone(string ...$lines): self
    {
        return new self(self::DANGER, array_values($lines));
    }
}
