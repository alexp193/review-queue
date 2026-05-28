<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReviewItemRequest;
use App\Http\Requests\StoreItemRequest;
use App\Http\Resources\ItemResource;
use App\Models\Item;
use App\Services\ItemService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/**
 * ItemController
 *
 * Thin controller — receives and validates input, delegates to ItemService,
 * returns consistent JSON responses via ItemResource.
 */
class ItemController extends Controller
{
    public function __construct(
        private readonly ItemService $service,
    ) {}

    /**
     * GET /api/items
     * List items with optional status filter, search, sort, and pagination.
     */
    public function index(Request $request): JsonResponse
    {
        // Validate query params. sort/direction are not validated with an allowlist
        // here — ItemService applies the allowlist and falls back to safe defaults,
        // so unknown values are silently ignored rather than returning 422.
        $filters = $request->validate([
            'status'    => ['nullable', 'string', 'in:pending,approved,rejected,all'],
            'search'    => ['nullable', 'string', 'max:200'],
            'sort'      => ['nullable', 'string'],
            'direction' => ['nullable', 'string'],
            'page'      => ['nullable', 'integer', 'min:1'],
            'per_page'  => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $paginator = $this->service->list($filters);

        return response()->json([
            'data' => ItemResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    /**
     * POST /api/items
     * Submit a new item to the queue. Runs the moderation heuristic on creation.
     */
    public function store(StoreItemRequest $request): JsonResponse
    {
        $item = $this->service->create($request->validated());

        return (new ItemResource($item))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * GET /api/items/{id}
     * Return a single item by ID.
     */
    public function show(Item $item): ItemResource
    {
        return new ItemResource($item);
    }

    /**
     * POST /api/items/{id}/review
     * Approve or reject a pending item.
     * Returns 422 if the item is already reviewed (enforced in service).
     */
    public function review(ReviewItemRequest $request, Item $item): ItemResource
    {
        $validated = $request->validated();

        $updated = $this->service->review(
            $item,
            $validated['action'],
            $validated['note'] ?? null,
        );

        return new ItemResource($updated);
    }
}
