<?php

namespace App\Enums;

/**
 * Review action values (user input).
 *
 * Used in: review request validation, business logic.
 */
enum ReviewAction: string
{
    case APPROVE = 'approve';
    case REJECT = 'reject';

    /**
     * Map to the corresponding ItemStatus.
     */
    public function toStatus(): ItemStatus
    {
        return match ($this) {
            self::APPROVE => ItemStatus::APPROVED,
            self::REJECT => ItemStatus::REJECTED,
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
