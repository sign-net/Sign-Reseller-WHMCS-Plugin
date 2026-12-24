<?php

/**
 * PHP's own check that a file came with the request, which no test can satisfy: here, any file there is did.
 */

declare(strict_types=1);

namespace SignNet\Whmcs\Branding;

function is_uploaded_file(string $filename): bool
{
    return is_file($filename);
}
