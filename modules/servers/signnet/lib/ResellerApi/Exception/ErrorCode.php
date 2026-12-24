<?php

declare(strict_types=1);

namespace SignNet\ResellerApi\Exception;

/**
 * Error codes the backend documents, as they appear in ApiException::$errorCode.
 *
 * The console answers codes in upper case inside its {"status": "Err"|"Fail"} envelope, and the
 * token endpoint in lower case as {"error": "code"}; both are lower-cased into one namespace, so
 * HOST_TAKEN becomes host_taken.
 */
final class ErrorCode
{
    public const INVALID_REQUEST = 'invalid_request';
    public const INVALID_CLIENT = 'invalid_client';
    public const UNAUTHORIZED = 'unauthorized';
    public const FORBIDDEN = 'forbidden';
    public const ACCESS_DENIED = 'access_denied';
    public const IP_NOT_ALLOWED = 'ip_not_allowed';
    public const INSUFFICIENT_SCOPE = 'insufficient_scope';
    public const SESSION_REQUIRED = 'session_required';
    public const INVALID_JSON = 'invalid_json';
    public const INVALID_TARGET = 'invalid_target';
    public const INVALID_QUANTITY = 'invalid_quantity';
    public const INVALID_PERIOD = 'invalid_period';
    public const INVALID_WINDOW = 'invalid_window';
    public const INVALID_QUERY = 'invalid_query';
    public const INVALID_EMAIL = 'invalid_email';
    public const INVALID_NAME = 'invalid_name';
    public const NAME_TOO_LONG = 'name_too_long';
    public const NO_PEOPLE = 'no_people';
    public const DUPLICATE_EMAIL = 'duplicate_email';
    public const TOO_MANY_PEOPLE = 'too_many_people';
    public const ALREADY_IN_DOMAIN = 'already_in_domain';
    public const OWNER_INVALID_EMAIL = 'owner_invalid_email';
    public const OWNER_INVALID_NAME = 'owner_invalid_name';
    public const DOMAIN_INVALID = 'domain_invalid';
    public const DOMAIN_EMPTY = 'domain_empty';
    public const DOMAIN_NOT_FOUND = 'domain_not_found';
    public const SAME_DOMAIN = 'same_domain';
    public const HOST_RESERVED = 'host_reserved';
    public const HOST_TAKEN = 'host_taken';
    public const HOST_UNDER_BASE = 'host_under_base';
    public const PRIVATE_LABEL_LIMIT_REACHED = 'private_label_limit_reached';
    public const INVALID_COLOR = 'invalid_color';
    public const INVALID_URL = 'invalid_url';
    public const TOO_MANY_SOCIAL_LINKS = 'too_many_social_links';
    public const NO_FILES = 'no_files';
    public const INVALID_IMAGE = 'invalid_image';
    public const INVALID_IMAGE_TYPE = 'invalid_image_type';
    public const INVALID_DATA = 'invalid_data';
    public const LIMIT_FILE_SIZE = 'limit_file_size';
    public const LIMIT_FILE_COUNT = 'limit_file_count';
    public const LIMIT_UNEXPECTED_FILE = 'limit_unexpected_file';
    public const EMPTY_CODE = 'empty_code';
    public const EMPTY_NAME = 'empty_name';
    public const DUPLICATE_ITEM = 'duplicate_item';
    public const NO_GRANTS = 'no_grants';
    public const CONFIRMATION_INVALID = 'confirmation_invalid';
    public const CONFIRMATION_EXPIRED = 'confirmation_expired';
    public const NOT_FOUND = 'not_found';
    public const ACCOUNT_GONE = 'account_gone';
    public const NOT_A_PRIVATE_LABEL = 'not_a_private_label';
    public const USER_NOT_FOUND = 'user_not_found';
    public const PACKAGE_NOT_FOUND = 'package_not_found';
    public const ADDON_NOT_FOUND = 'addon_not_found';
    public const NOT_ASSIGNED = 'not_assigned';
    public const CODE_IN_USE = 'code_in_use';
    public const CATALOGUE_FULL = 'catalogue_full';
    public const ADDON_IN_USE = 'addon_in_use';
    public const PACKAGE_INACTIVE = 'package_inactive';
    public const ADDON_INACTIVE = 'addon_inactive';
    public const ALREADY_ASSIGNED = 'already_assigned';
    public const ALREADY_ATTACHED = 'already_attached';
    public const NO_SUBSCRIPTION = 'no_subscription';
    public const SUSPENDED_BY_PLATFORM = 'suspended_by_platform';
    public const CANNOT_REMOVE_OWNER = 'cannot_remove_owner';
    public const SEAT_QUOTA_REACHED = 'seat_quota_reached';
    public const TOO_FREQUENT = 'too_frequent';
    public const INTERNAL_SERVER_ERROR = 'internal_server_error';

    private function __construct()
    {
    }
}
