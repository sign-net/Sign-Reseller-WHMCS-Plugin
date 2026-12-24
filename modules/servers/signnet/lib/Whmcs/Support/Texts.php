<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Support;

/**
 * The texts customers read, by their keys in texts.php. forCustomer() gives them in the language WHMCS is showing,
 * as far as the reseller has put them in WHMCS's language files. new Texts() gives them in the plugin's own English:
 * for administrators, who read some of them too, and for what is logged or stored.
 */
final class Texts
{
    private const ENGLISH = __DIR__ . '/../../../texts.php';
    private const PREFIX = 'signnet_';

    /** @var array<string, string>|null */
    private static ?array $english = null;

    public function __construct(private readonly bool $isForCustomer = false)
    {
    }

    public static function forCustomer(): self
    {
        return new self(true);
    }

    /**
     * @param array<string, string|int> $values Name => what to put where the text says :name.
     *
     * @return string Plain text, for the page to escape.
     */
    public function get(string $key, array $values = []): string
    {
        $places = [];
        foreach ($values as $name => $value) {
            $places[':' . $name] = (string) $value;
        }

        // All at once, so a value that looks like a place stays as it is.
        return strtr($this->text($key), $places);
    }

    /**
     * @return array<string, string> Every text by its key without "signnet_", for a template to show those that
     *     need no value.
     */
    public function all(): array
    {
        $texts = [];
        foreach (array_keys(self::english()) as $key) {
            $texts[substr($key, strlen(self::PREFIX))] = $this->text($key);
        }

        return $texts;
    }

    private function text(string $key): string
    {
        return ($this->isForCustomer ? self::translated($key) : null) ?? self::english()[$key] ?? $key;
    }

    /**
     * What WHMCS's language files say in the language it is showing. Where they have no text, it answers the key or
     * nothing, and it documents Lang only for its own pages and hooks: whatever is no text counts as none.
     */
    private static function translated(string $key): ?string
    {
        try {
            $text = \Lang::trans($key);
        } catch (\Throwable) {
            return null;
        }
        // Blank, or not UTF-8.
        if (!is_string($text) || $text === $key || preg_match('/\S/u', $text) !== 1) {
            return null;
        }

        // Those files hold HTML, so "&amp;" may stand for "&".
        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * @return array<string, string>
     */
    private static function english(): array
    {
        if (self::$english === null) {
            $fault = 'it is missing or empty';
            try {
                self::$english = self::file();
            } catch (\Throwable $broken) {
                self::$english = [];
                $fault = $broken->getMessage();
            }
            if (self::$english === []) {
                // Changed by hand, or lost or cut short by an upload: orders and pages go on without its words.
                logActivity('Sign.net: customers\' pages have no words, because modules/servers/signnet/texts.php is '
                    . 'damaged: ' . $fault . '. Upload the plugin\'s own copy of it again.');
            }
        }

        return self::$english;
    }

    /**
     * @return array<string, string>
     */
    private static function file(): array
    {
        $_LANG = [];
        include self::ENGLISH;

        return $_LANG;
    }
}
