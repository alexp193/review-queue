# Review Queue

A full-stack application for reviewing a queue of submitted items. Reviewers can browse, filter, search, and sort pending submissions, then approve or reject each item with an optional note. A moderation heuristic automatically scores each item on submission.


## How to Run

### Prerequisites

| Tool       | Version  |
|------------|----------|
| PHP        | 8.3+     |
| Composer   | 2.x      |
| Node.js    | 22.x     |
| PostgreSQL | 16+      |

### Backend

```bash
cd backend
composer install
cp .env.example .env
# Edit .env — set DB_USERNAME to your local Postgres user
php artisan key:generate
createdb review_queue
php artisan migrate
php artisan db:seed
php artisan serve
```

Backend runs at **http://localhost:8000**

### Frontend

```bash
cd frontend
npm install
cp .env.example .env
npm run dev
```

Frontend runs at **http://localhost:5173**

### Tests

```bash
createdb review_queue_test
cd backend
php artisan test
```

## Key Decisions

### Data Model

The application uses two domain tables:

1. `items` — the main review queue table
2. `item_review_events` — a minimal audit trail for review decisions

Laravel also creates its internal `migrations` table, but that is framework metadata and not part of the application domain.

#### `items`

The `items` table stores every submitted item and its current review state.

The queue is modeled using the `status` column:

- `pending` — item is waiting in the active review queue
- `approved` — item was reviewed and approved
- `rejected` — item was reviewed and rejected

The active queue is therefore represented by:

```sql
SELECT *
FROM items
WHERE status = 'pending'
ORDER BY created_at ASC;
```

**Why this approach**: A single table with a status column keeps the data model simple and queryable. The "queue" is a business concept, not a technical implementation — there's no need for a separate queue table or infrastructure. This design makes filtering by status trivial, supports efficient indexing on `(status, created_at)`, and allows historical analysis of all items regardless of their current state. The `item_review_events` table provides an immutable audit trail without complicating the main query patterns.

### API design

Four endpoints under `/api`:
- `POST /api/items` — submit an item, runs heuristic synchronously, returns 201
- `GET /api/items` — list with status filter, search (Postgres ILIKE), sort, direction, pagination
- `GET /api/items/{id}` — fetch single item
- `POST /api/items/{id}/review` — approve or reject; returns **409** if already reviewed (changed from 422 to use semantic HTTP status)

Thin controllers delegate all logic to `ItemService`. Input validation lives in Form Request classes. Responses go through `ItemResource` to avoid accidentally leaking columns.

The state machine (`pending → approved/rejected`) is enforced in the service layer with **transactional locking** to prevent race conditions. All API errors use a consistent JSON format with named error codes (`ApiException` class), and structured logging captures all review actions.

Pagination uses stable ordering (`id` as tie-breaker) to prevent inconsistent results when multiple items have the same sort value. The `per_page` parameter is capped at 50 rather than rejected, so large values return 200 with `meta.per_page = 50`.

**Why this approach**: RESTful endpoints map naturally to CRUD operations and make the API predictable. Thin controllers keep business logic testable and reusable. Form Requests centralize validation rules so they're declared once and enforced consistently. Using `ItemResource` prevents accidental exposure of internal fields (like raw database timestamps or soft-delete flags if added later). Semantic HTTP status codes (409 for conflict, 422 for validation) communicate intent clearly to API clients. Transactional locking prevents race conditions in production without requiring distributed locks or external coordination.

### Persistence: Postgres

Chosen because the review queue is a persistent business workflow — items must survive restarts. Postgres gives realistic filtering, sorting, and indexing. The `jsonb` type for `flags` avoids a separate table for a simple list of string identifiers.

I intentionally did not add Redis, RabbitMQ, Kafka, or Laravel Queues. The heuristic runs synchronously in milliseconds — no background processing is needed.

**Why this approach**: Postgres provides ACID guarantees critical for a review workflow where consistency matters (we can't lose review decisions or accidentally double-process items). Its full-text search capabilities (ILIKE), indexing, and `jsonb` support handle this workload without additional infrastructure. Running the heuristic synchronously keeps the architecture simple — the API call completes in ~50ms including heuristic scoring, so there's no user-facing latency to hide. Avoiding message queues eliminates failure modes (dead letter queues, retry logic, idempotency concerns) that aren't needed for this use case.

### Heuristic design

`ModerationHeuristicService` implements each rule as a separate private method, registered in a `rules()` array. Adding a new rule is one new method plus one line in the array. Scores accumulate across rules and are capped at 100. Thresholds: ≥70 → reject, ≥40 → review, otherwise → approve.

**Why this approach**: The rule-based architecture makes the heuristic easy to extend and test. Each rule is isolated, testable in isolation, and self-documenting. The `rules()` registry makes it trivial to see which checks are active and to temporarily disable rules for experimentation. Accumulating scores rather than short-circuiting on first match allows multiple signals to compound (e.g., suspicious keywords + excessive links). The threshold-based approach provides clear decision boundaries that can be tuned based on precision/recall metrics without changing the rule implementations.

---

## Assumptions

1. No authentication or user roles — any visitor can submit or review items.
2. A reviewer sees all items regardless of who submitted them.
3. The heuristic runs on creation only.
4. `reviewed_at` precision to the second is sufficient.
5. `flags` stores string identifiers (`suspicious_keyword`) — the UI formats them for display.

---

## Tradeoffs

### Optimized for
- Working end-to-end flow with minimal moving parts
- Code that is easy to explain, walk through, and modify
- Clear state transitions enforced at the backend level with pessimistic locking
- Explicit, readable code over clever abstractions
- **Production-ready reliability** (transactional locking, audit trail, DB constraints, structured logging)
- **Maintainability** (enums, consistent error handling, comprehensive tests)

### Intentionally not built
- Authentication and authorization (out of scope for this assignment)
- Real-time updates (WebSockets/SSE) — polling would work for this use case
- Bulk review actions — individual reviews with audit trail are more important
- Rate limiting — would add in production based on usage patterns
- Docker / CI/CD — local setup works reliably
- Full accessibility audit — would prioritize in production
- Frontend tests — backend tests provide the most value at this stage
- Soft deletes or item versioning — not required for the review workflow

**Note**: The second iteration addressed the production concerns (locking, audit trail) that were deliberately omitted in the first submission.

---

## Testing

### What was tested and why

**Feature tests (`tests/Feature/ItemTest.php`)** — 14 tests:
- Create item stores it as `pending` — verifies the happy path end-to-end
- Create item runs heuristic and stores results — verifies the service is wired correctly
- Listing items supports status filter — verifies the main query filter works
- Listing items supports search — verifies both title and content are searched
- Reviewing saves note, `reviewed_at`, and changes status — verifies the full review persists correctly
- Reviewing an already-reviewed item returns 409 — verifies state machine enforcement with semantic HTTP status
- Reviewing with invalid action returns 422 — verifies request validation
- Pagination metadata is returned — verifies the stretch goal works
- per_page is capped at 50 — verifies large per_page values are capped instead of rejected
- Invalid sort falls back safely — verifies invalid sort parameters don't cause SQL errors
- Reviewing creates audit trail event — verifies `item_review_events` record is created
- Audit trail preserves status transitions — verifies correct `from_status` and `to_status` values
- Database enforces risk score range — verifies CHECK constraint rejects scores > 100
- Item model uses enum for status — verifies enum casting works

**Unit tests (`tests/Unit/ModerationHeuristicTest.php`)** — 1 test:
- Suspicious content increases score, adds flags, and suggests rejection — verifies the rule engine produces correct output across multiple rules firing together

**Total: 15 tests, 57 assertions**

### What was not tested and why
- Frontend component behavior — backend tests provide the most value for this assignment
- Concurrent review attempts (testing pessimistic locking) — would require parallel test execution, out of scope
- Every validation edge case — diminishing returns after the core cases are covered
- Performance / load testing — not relevant at this stage
- Log output verification — logs are for humans/monitoring, not part of the API contract