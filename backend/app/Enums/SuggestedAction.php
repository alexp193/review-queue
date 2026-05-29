<?php

namespace App\Enums;

/**
 * Suggested action values from the moderation heuristic.
 *
 * Used in: items.suggested_action column, heuristic service.
 */
enum SuggestedAction: string
{
    case APPROVE = 'approve';
    case REVIEW = 'review';
    case REJECT = 'reject';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
