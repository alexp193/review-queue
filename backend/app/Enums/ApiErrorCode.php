<?php

namespace App\Enums;

/**
 * Named API error codes for consistent error handling.
 */
enum ApiErrorCode: string
{
    case ITEM_NOT_FOUND = 'ITEM_NOT_FOUND';
    case ITEM_ALREADY_REVIEWED = 'ITEM_ALREADY_REVIEWED';
    case INVALID_REVIEW_ACTION = 'INVALID_REVIEW_ACTION';
    case VALIDATION_ERROR = 'VALIDATION_ERROR';
    case INTERNAL_ERROR = 'INTERNAL_ERROR';
}
