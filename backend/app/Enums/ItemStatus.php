<?php

namespace App\Enums;

/**
 * Item status values.
 *
 * Used in: items.status column, validation, business logic.
 */
enum ItemStatus: string
{
    case PENDING = 'pending';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';

    /**
     * Get all valid status values as an array.
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
