<?php

namespace App\Services;

use App\Models\Item;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Response;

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

        return Item::create([
            'title'            => $data['title'],
            'content'          => $data['content'],
            'status'           => 'pending',
            'risk_score'       => $assessment['risk_score'],
            'suggested_action' => $assessment['suggested_action'],
            'flags'            => $assessment['flags'],
        ]);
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
        if ($status !== 'all' && in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $query->where('status', $status);
        }

        // Full-text search across title and content.
        if (!empty($filters['search'])) {
            $term = $filters['search'];
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(title) LIKE ?', ['%' . strtolower($term) . '%'])
                  ->orWhereRaw('LOWER(content) LIKE ?', ['%' . strtolower($term) . '%']);
            });
        }

        // Sort — strict allowlist to prevent SQL injection via query params.
        $allowedSorts = ['created_at', 'risk_score', 'status'];
        $sort         = in_array($filters['sort'] ?? '', $allowedSorts, true)
            ? $filters['sort']
            : 'created_at';

        $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sort, $direction);

        // Pagination — default 20 per page, max 50.
        $perPage = min((int) ($filters['per_page'] ?? 20), 50);
        $perPage = max($perPage, 1);

        return $query->paginate($perPage);
    }

    /**
     * Review a pending item (approve or reject).
     *
     * @param Item   $item   The item to review.
     * @param string $action 'approve' or 'reject'.
     * @param string|null $note Optional reviewer note.
     *
     * @throws HttpResponseException if the item is not pending.
     */
    public function review(Item $item, string $action, ?string $note): Item
    {
        // Backend enforces the state machine — already-reviewed items cannot
        // be reviewed again, regardless of what the frontend sends.
        if (!$item->isPending()) {
            throw new HttpResponseException(
                response()->json([
                    'message' => 'This item has already been reviewed and cannot be reviewed again.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY)
            );
        }

        $item->update([
            'status'        => $action === 'approve' ? 'approved' : 'rejected',
            'reviewer_note' => $note,
            'reviewed_at'   => now(),
        ]);

        return $item->fresh();
    }
}
