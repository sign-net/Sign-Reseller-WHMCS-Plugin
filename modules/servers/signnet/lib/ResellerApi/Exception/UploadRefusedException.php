<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Exception;

/**
 * An uploaded file was turned away with none of Sign.net's own codes: something in front of its API answered, or the
 * upload address is not one of Sign.net's.
 */
final class UploadRefusedException extends ApiException
{
}
