# Review Queue

A full-stack application for reviewing a queue of submitted items. Reviewers can browse, filter, search, and sort pending submissions, then approve or reject each item with an optional note. A moderation heuristic automatically scores each item on submission.

---

## Moderation Heuristic

Every item is automatically analyzed on submission by `ModerationHeuristicService`. It runs synchronously and stores three fields with each item:

| Field              | Description                                             |
|--------------------|---------------------------------------------------------|
| `risk_score`       | Integer 0–100. Accumulates across all rules.            |
| `flags`            | Array of string tags identifying which rules fired.     |
| `suggested_action` | `approve`, `review`, or `reject` based on score.        |

**Rules (each is a separate private method):**
- `suspicious_keyword` — detects words like spam, fraud, phishing, scam, urgent (+20 per keyword, max +40)
- `low_information` — content under 20 characters (+15)
- `multiple_links` — two or more URLs in the content (+25)
- `aggressive_formatting` — all-caps title (+10)

**Score thresholds:** ≥ 70 → suggest reject · ≥ 40 → suggest review · < 40 → suggest approve

The results are shown to the reviewer in the item detail modal. The reviewer always makes the final decision — the heuristic is advisory only.

**Designed for the follow-up interview:** each rule is a separate method registered in a `rules()` array, so adding or modifying a rule is a one-method change with no impact on the rest of the service.

---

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

---

## Key Decisions

### Data model

Single `items` table with a `status` column (`pending`, `approved`, `rejected`). The queue is modeled as rows where `status = pending`, ordered by `created_at`. This is intentionally simple — the "queue" is a business concept, not a technical one.

```sql
SELECT * FROM items WHERE status = 'pending' ORDER BY created_at ASC
```

Key columns: `risk_score` (integer 0–100), `flags` (jsonb array), `suggested_action` (string), `reviewer_note`, `reviewed_at`.

Indexes on `(status, created_at)` and `(risk_score)` cover the primary query patterns.

I used string columns for `status` and `suggested_action` instead of Postgres native enums — adding a new value requires only a code change, not a schema migration.

### API design

Four endpoints under `/api`:
- `POST /api/items` — submit an item, runs heuristic synchronously, returns 201
- `GET /api/items` — list with status filter, search, sort, direction, pagination
- `GET /api/items/{id}` — fetch single item
- `POST /api/items/{id}/review` — approve or reject; returns 422 if already reviewed

Thin controllers delegate all logic to `ItemService`. Input validation lives in Form Request classes. Responses go through `ItemResource` to avoid accidentally leaking columns.

The state machine (`pending → approved/rejected`) is enforced in the service layer, not just the frontend.

### Persistence: Postgres

Chosen because the review queue is a persistent business workflow — items must survive restarts. Postgres gives realistic filtering, sorting, and indexing. The `jsonb` type for `flags` avoids a separate table for a simple list of string identifiers.

I intentionally did not add Redis, RabbitMQ, Kafka, or Laravel Queues. The heuristic runs synchronously in milliseconds — no background processing is needed.

### Heuristic design

`ModerationHeuristicService` implements each rule as a separate private method, registered in a `rules()` array. Adding a new rule is one new method plus one line in the array. Scores accumulate across rules and are capped at 100. Thresholds: ≥70 → reject, ≥40 → review, otherwise → approve.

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
- Code that is easy to explain, walk through, and modify in an interview
- Clear state transitions enforced at the backend level
- Explicit, readable code over clever abstractions

### Intentionally not built
- Authentication and authorization (out of scope)
- Item locking — two reviewers could act on the same item simultaneously (production concern)
- Audit log / history of review actions
- Real-time updates (WebSockets/SSE)
- Bulk review actions
- Rate limiting
- Docker / CI/CD
- Full accessibility audit
- Frontend tests

---

## Testing

### What was tested and why

**Feature tests (`tests/Feature/ItemTest.php`)** — 8 tests:
- Create item stores it as `pending` — verifies the happy path end-to-end
- Create item runs heuristic and stores results — verifies the service is wired correctly
- Status filter returns only matching items — verifies the main query filter
- Search filters by title and content — verifies both columns are searched
- Review saves note, `reviewed_at`, and changes status — verifies the full review persists correctly
- Already-reviewed item returns 422 — verifies state machine enforcement
- Invalid action returns 422 — verifies request validation
- Pagination metadata is returned — verifies the stretch goal works

**Unit tests (`tests/Unit/ModerationHeuristicTest.php`)** — 1 test:
- High-risk content scores ≥ 70 and suggests reject — verifies the rule engine produces correct output across multiple rules firing together

### What was not tested and why
- Frontend component behavior — backend tests provide the most value for this assignment
- Every validation edge case — diminishing returns after the core cases are covered
- Performance / load testing — not relevant at this stage
