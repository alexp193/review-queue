<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Audit trail for review actions on items.
 *
 * Records status transitions for compliance and debugging.
 */
class ItemReviewEvent extends Model
{
    protected $fillable = [
        'item_id',
        'from_status',
        'to_status',
        'reviewer_note',
    ];

    /**
     * Get the item that was reviewed.
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
