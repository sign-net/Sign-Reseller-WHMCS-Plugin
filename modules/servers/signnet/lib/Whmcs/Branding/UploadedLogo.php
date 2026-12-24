<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Branding;

use SignNet\ResellerApi\Model\LogoImage;

/**
 * Reads the logo someone chose in a form.
 */
final class UploadedLogo
{
    /**
     * @param mixed $file What PHP says of one file field ($_FILES).
     *
     * @return LogoImage|null Null when no file was chosen.
     *
     * @throws BrandingException
     */
    public static function read(mixed $file): ?LogoImage
    {
        $upload = is_array($file) ? $file : [];
        $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw BrandingException::tooLarge();
        }
        $path = $upload['tmp_name'] ?? null;
        if ($error !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
            throw BrandingException::notReceived();
        }
        if ((int) filesize($path) > LogoImage::MAX_BYTES) {
            throw BrandingException::tooLarge();
        }

        return LogoImage::of((string) file_get_contents($path)) ?? throw BrandingException::notALogo();
    }
}
