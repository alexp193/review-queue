<?php

namespace App\Models;

use App\Enums\ItemStatus;
use App\Enums\SuggestedAction;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Item extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'content',
        'status',
        'risk_score',
        'suggested_action',
        'flags',
        'reviewer_note',
        'reviewed_at',
    ];

    protected $casts = [
        'flags'       => 'array',
        'reviewed_at' => 'datetime',
        'risk_score'  => 'integer',
        'status'      => ItemStatus::class,
        'suggested_action' => SuggestedAction::class,
    ];

    /**
     * Whether the item is still in the queue waiting for review.
     */
    public function isPending(): bool
    {
        return $this->status === ItemStatus::PENDING;
    }

    /**
     * Whether the item has been reviewed (approved or rejected).
     */
    public function isReviewed(): bool
    {
        return $this->status === ItemStatus::APPROVED || $this->status === ItemStatus::REJECTED;
    }

    /**
     * Get all review events for this item (audit trail).
     */
    public function reviewEvents(): HasMany
    {
        return $this->hasMany(ItemReviewEvent::class);
    }
}
