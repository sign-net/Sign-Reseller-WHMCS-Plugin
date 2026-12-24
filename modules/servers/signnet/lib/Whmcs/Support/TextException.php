<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Support;

/**
 * Why something was not done, in one of the texts customers read. The message is the plugin's English; in() says it in
 * the words of whoever reads it.
 */
abstract class TextException extends \RuntimeException
{
    /**
     * @param string $key The text's key in texts.php.
     * @param array<string, string|int> $values What stands in place of :name in it.
     */
    final protected function __construct(private readonly string $key, private readonly array $values = [])
    {
        parent::__construct((new Texts())->get($key, $values));
    }

    public function in(Texts $texts): string
    {
        return $texts->get($this->key, $this->values);
    }
}
