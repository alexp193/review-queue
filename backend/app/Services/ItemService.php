<?php

namespace App\Services;

use App\Enums\ItemStatus;
use App\Enums\ReviewAction;
use App\Exceptions\ApiException;
use App\Models\Item;
use App\Models\ItemReviewEvent;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ItemService
 *
 * Contains all business logic for items.
 * Controllers stay thin — they delegate here and return responses.
 */
class ItemService
{
    public function __construct(
        private readonly ModerationHeuristicService $heuristic,
    ) {}

    /**
     * Create a new item.
     * Runs the heuristic immediately on creation and persists the results.
     *
     * @param array{title: string, content: string} $data
     */
    public function create(array $data): Item
    {
        $assessment = $this->heuristic->analyze($data['title'], $data['content']);

        $item = Item::create([
            'title'            => $data['title'],
            'content'          => $data['content'],
            'status'           => ItemStatus::PENDING,
            'risk_score'       => $assessment['risk_score'],
            'suggested_action' => $assessment['suggested_action'],
            'flags'            => $assessment['flags'],
        ]);

        Log::info('Item created', [
            'item_id' => $item->id,
            'risk_score' => $item->risk_score,
            'suggested_action' => $item->suggested_action->value,
            'flags' => $item->flags,
        ]);

        return $item;
    }

    /**
     * List items with optional status filter, search, sort, and pagination.
     *
     * @param array{
     *   status?: string,
     *   search?: string,
     *   sort?: string,
     *   direction?: string,
     *   page?: int,
     *   per_page?: int,
     * } $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        $query = Item::query();

        // Status filter — 'all' or missing means no filter.
        $status = $filters['status'] ?? 'all';
        if ($status !== 'all' && in_array($status, ItemStatus::values(), true)) {
            $query->where('status', $status);
        }

        // Full-text search across title and content using Postgres ILIKE.
        if (!empty($filters['search'])) {
            $term = '%' . $filters['search'] . '%';
            $query->where(function ($q) use ($term) {
                $q->where('title', 'ILIKE', $term)
                  ->orWhere('content', 'ILIKE', $term);
            });
        }

        // Sort — strict allowlist to prevent SQL injection via query params.
        $allowedSorts = ['created_at', 'risk_score', 'status'];
        $sort         = in_array($filters['sort'] ?? '', $allowedSorts, true)
            ? $filters['sort']
            : 'created_at';

        $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        // Apply sort with stable ordering (id as tie-breaker)
        $query->orderBy($sort, $direction)
              ->orderBy('id', $direction);

        // Pagination — cap per_page at 50, don't reject large values
        $perPage = (int) ($filters['per_page'] ?? 20);
        $perPage = max(1, min($perPage, 50));

        return $query->paginate($perPage);
    }

    /**
     * Review a pending item (approve or reject).
     *
     * Uses database transaction with row-level locking to prevent race conditions
     * when multiple reviewers act on the same item simultaneously.
     *
     * @param Item         $item   The item to review.
     * @param ReviewAction $action The review action (approve or reject).
     * @param string|null  $note   Optional reviewer note.
     *
     * @throws ApiException if the item is not pending.
     */
    public function review(Item $item, ReviewAction $action, ?string $note): Item
    {
        return DB::transaction(function () use ($item, $action, $note) {
            // Re-fetch the item with a pessimistic lock to prevent concurrent modifications.
            // This ensures we're working with the latest state and no other transaction
            // can modify this row until we commit.
            $lockedItem = Item::where('id', $item->id)->lockForUpdate()->first();

            if (!$lockedItem) {
                throw ApiException::itemNotFound();
            }

            // Backend enforces the state machine — already-reviewed items cannot
            // be reviewed again, regardless of what the frontend sends.
            if (!$lockedItem->isPending()) {
                Log::warning('Attempted to review already-reviewed item', [
                    'item_id' => $lockedItem->id,
                    'current_status' => $lockedItem->status->value,
                ]);

                throw ApiException::itemAlreadyReviewed();
            }

            $previousStatus = $lockedItem->status;
            $newStatus = $action->toStatus();

            // Update the item status.
            $lockedItem->update([
                'status'        => $newStatus,
                'reviewer_note' => $note,
                'reviewed_at'   => now(),
            ]);

            // Create audit trail event in the same transaction.
            ItemReviewEvent::create([
                'item_id'       => $lockedItem->id,
                'from_status'   => $previousStatus->value,
                'to_status'     => $newStatus->value,
                'reviewer_note' => $note,
            ]);

            Log::info('Item reviewed', [
                'item_id' => $lockedItem->id,
                'from_status' => $previousStatus->value,
                'to_status' => $newStatus->value,
                'action' => $action->value,
            ]);

            return $lockedItem->fresh();
        });
    }
}
