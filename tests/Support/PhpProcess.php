<?php

declare(strict_types=1);

namespace SignNet\Tests\Support;

use PHPUnit\Framework\Assert;

/**
 * A fresh PHP process without Composer, for what the plugin's files do when nothing else loads its classes.
 */
final class PhpProcess
{
    /**
     * Runs the script, which prints JSON, and answers what it printed.
     *
     * @return array<mixed>
     */
    public static function run(string $script, string $argument): array
    {
        $process = proc_open(
            [PHP_BINARY, '-r', $script, $argument],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        if (!is_resource($process)) {
            Assert::fail('Could not start a PHP process.');
        }
        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        Assert::assertSame(0, proc_close($process), $output . $errors);
        $printed = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        Assert::assertIsArray($printed);

        return $printed;
    }
}
