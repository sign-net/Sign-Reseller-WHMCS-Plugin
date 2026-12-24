<?php

declare(strict_types=1);

namespace SignNet\Tests\Support;

/**
 * An uploaded file, deleted when the tests end.
 */
final class Upload
{
    /**
     * @return array{tmp_name: string, error: int} What PHP says of it ($_FILES).
     */
    public static function of(string $contents): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'signnet');
        file_put_contents($path, $contents);
        register_shutdown_function(static fn (): bool => @unlink($path));

        return ['tmp_name' => $path, 'error' => UPLOAD_ERR_OK];
    }
}
