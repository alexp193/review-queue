# Review Queue

A full-stack application for reviewing a queue of submitted items. Reviewers can browse, filter, search, and sort pending submissions, then approve or reject each item with an optional note. A moderation heuristic automatically scores each item on submission.

---

## Project Structure

```
review/
  backend/    Laravel 13 API
  frontend/   Vue 3 + Vite UI
  README.md
```

---

## Prerequisites

| Tool       | Version       | Notes                                        |
|------------|---------------|----------------------------------------------|
| PHP        | 8.3+          | e.g. `brew install php` on macOS             |
| Composer   | 2.x           | https://getcomposer.org/download/            |
| Node.js    | 22.x          | Via nvm: `nvm use 22`                        |
| npm        | 10+           | Comes with Node                              |
| PostgreSQL | 16+           | e.g. `brew install postgresql@16` on macOS   |

---

## Running the Backend

### 1. Install dependencies

```bash
cd backend
composer install
```

### 2. Configure the environment

```bash
cp .env.example .env
```

Edit `.env` and set your local Postgres credentials:

```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=review_queue
DB_USERNAME=your_postgres_user
DB_PASSWORD=
```

Also confirm the CORS origin matches your frontend URL:

```env
CORS_ALLOWED_ORIGINS=http://localhost:5173
```

### 3. Create the database

```bash
createdb review_queue
```

### 4. Generate application key

```bash
php artisan key:generate
```

### 5. Run migrations

```bash
php artisan migrate
```

### 6. Seed sample data

```bash
php artisan db:seed
```

This creates 42 items across all statuses (pending, approved, rejected) and all risk levels, including examples that trigger every heuristic flag.

### 7. Start the backend

```bash
php artisan serve
```

Backend runs at **http://localhost:8000**

---

## Running the Frontend

### 1. Install dependencies

```bash
cd frontend
npm install
```

### 2. Configure the environment

```bash
cp .env.example .env
```

The default `.env.example` already points to the backend:

```env
VITE_API_BASE_URL=http://localhost:8000
```

### 3. Start the development server

```bash
npm run dev
```

Frontend runs at **http://localhost:5173**

---

## Running Tests

```bash
cd backend
php artisan test
```

Tests use the same local Postgres credentials from your .env, but the database name is overridden to review_queue_test by phpunit.xml.

```bash
createdb review_queue_test
```

---

## API Overview

All endpoints are prefixed with `/api`.

### `POST /api/items`
Submit a new item to the queue.

**Request body:**
```json
{
  "title": "string (required, max 255)",
  "content": "string (required, max 5000)"
}
```

**Response:** `201 Created` with the created item including heuristic results.

**Behavior:** Item is stored with `status = pending`. The moderation heuristic runs synchronously and the results (`risk_score`, `flags`, `suggested_action`) are stored with the item.

---

### `GET /api/items`
List items with filtering, search, sorting, and pagination.

**Query params:**

| Param       | Values                                  | Default      |
|-------------|----------------------------------------|--------------|
| `status`    | `pending`, `approved`, `rejected`, `all` | `all`        |
| `search`    | string                                  | —            |
| `sort`      | `created_at`, `risk_score`, `status`    | `created_at` |
| `direction` | `asc`, `desc`                           | `desc`       |
| `page`      | integer                                 | `1`          |
| `per_page`  | integer, max 50                         | `20`         |

**Response:**
```json
{
  "data": [...],
  "meta": {
    "current_page": 1,
    "last_page": 3,
    "per_page": 20,
    "total": 42
  }
}
```

**Notes:**
- `status=all` returns items of every status (no filter applied).
- Unknown `sort` values silently fall back to `created_at`. Unknown `direction` values fall back to `desc`. The allowlist is applied inside the service, not as a validation error.
- Empty `search` is treated as no search filter.

---

### `GET /api/items/{id}`
Return a single item by ID. Returns `404` if not found.

---

### `POST /api/items/{id}/review`
Approve or reject a pending item.

**Request body:**
```json
{
  "action": "approve | reject",
  "note": "optional string (max 1000)"
}
```

**Response:** `200 OK` with the updated item.

**Error cases:**
- `404` — item does not exist
- `422` — item is already reviewed (state machine enforced by the backend)
- `422` — invalid `action` value

---

## Data Model

Single `items` table:

| Column             | Type                | Notes                                      |
|--------------------|---------------------|--------------------------------------------|
| `id`               | bigint PK           | Auto-increment                             |
| `title`            | varchar(255)        | Required                                   |
| `content`          | text                | Required                                   |
| `status`           | string              | `pending`, `approved`, `rejected`          |
| `risk_score`       | integer 0–100       | Set by heuristic on creation               |
| `suggested_action` | string              | `approve`, `review`, `reject`              |
| `flags`            | jsonb array         | Set by heuristic on creation               |
| `reviewer_note`    | text, nullable      | Set only when item is reviewed             |
| `reviewed_at`      | timestamp, nullable | Set only when item is reviewed             |
| `created_at`       | timestamp           | Auto                                       |
| `updated_at`       | timestamp           | Auto                                       |

**Indexes:**
- `(status, created_at)` — covers the primary queue query: `WHERE status = 'pending' ORDER BY created_at`
- `(risk_score)` — covers risk-score sorting, common in moderation views

---

## Key Decisions

### Persistence: Postgres

I chose Postgres because the review queue is a persistent business workflow. Items must survive application restarts. Postgres gives a realistic foundation for filtering, sorting, and indexing — and it matches what would be used in production. The query patterns (filtering by status, ordering by date or score) map naturally to indexed relational columns.

### Queue modeling: status in the database

The queue is modeled as rows in the `items` table with `status = pending`, ordered by `created_at`. This is intentionally simple and directly matches the product requirement. The "queue" is a business concept, not a technical one.

```sql
-- The main queue query
SELECT * FROM items WHERE status = 'pending' ORDER BY created_at ASC
```

### Why no message queue (Redis, RabbitMQ, Kafka, Laravel Queues)

I intentionally did not add any message queue infrastructure. The assignment does not require asynchronous background processing, retries, or event streaming. The moderation heuristic runs synchronously during item creation and completes in milliseconds. Adding a broker would add significant operational complexity without improving the review workflow.

### Why no Docker

I kept the setup as a local PHP + Node + Postgres stack without Docker to stay focused on the core product. The setup instructions above cover local installation. In a production or team environment I would use Docker Compose or a standardized dev container.

### String columns for `status` and `suggested_action`

I used `string` columns instead of Postgres native enums. This means adding a new status (e.g., `escalated`) or a new suggested action requires only a code change, not a schema migration. Allowed values are enforced in Laravel validation and service logic.

### Thin controllers, services pattern

Controllers receive requests, validate input (via Form Requests), and return responses. All business logic lives in `ItemService` and `ModerationHeuristicService`. This makes the code easy to understand, test, and modify — the follow-up interview can change the heuristic or review flow without touching the controller.

### Heuristic design: discrete rules

The `ModerationHeuristicService` implements each rule as a separate private method. Adding a new rule means adding one new method and registering it in the `rules()` array. This design was chosen specifically because the follow-up is likely to ask to add or modify a rule.

```php
// Adding a new rule is this simple:
fn ($title, $content) => $this->checkNewRule($title, $content),
```

### Pagination as the single stretch goal

Pagination was included because it directly serves the core use case: a review queue can grow to thousands of items, making unbounded list responses impractical. It integrates cleanly with the existing filter/search/sort chain and required minimal additional code.

---

## Assumptions

1. No authentication or user roles are needed. Any visitor can submit or review items.
2. A reviewer sees all items regardless of who submitted them.
3. The heuristic runs on creation only. Editing an item (not in scope) would re-trigger it.
4. `reviewed_at` precision to the second is sufficient.
5. The `flags` field stores string identifiers (`suspicious_keyword`, not human-readable labels) — the UI formats them.

---

## Tradeoffs

### Optimized for
- Working end-to-end flow with minimal moving parts
- Code that is easy to explain, walk through, and modify in an interview setting
- Clear state transitions enforced at the backend level
- Explicit, readable code over clever abstractions

### Intentionally not built
- Authentication and authorization (out of scope)
- Reviewer assignment or item locking (prevents two reviewers acting on the same item simultaneously — production concern)
- Audit log / history of all review actions
- Real-time updates (WebSockets/SSE)
- Bulk review actions
- External AI/ML moderation service
- Rate limiting
- Deployment configuration (CI/CD, Docker, etc.)
- Full accessibility audit
- Comprehensive frontend test coverage

---

## Testing

### What was tested and why

**Feature tests (`tests/Feature/ItemTest.php`)** — 8 tests covering the API endpoints:
- Creating an item stores it as `pending` — verifies the happy path works end-to-end
- Heuristic fields are populated on creation — verifies the service is wired correctly
- Status filtering returns only matching items — verifies the main query filter
- Search filters by title and content — verifies both columns are searched
- Review saves note, `reviewed_at`, and changes status — verifies the full review persists correctly
- Reviewing an already-reviewed item returns 422 — verifies state machine enforcement
- Invalid action returns 422 — verifies request validation
- Pagination metadata is returned — verifies the stretch goal works

**Unit tests (`tests/Unit/ModerationHeuristicTest.php`)** — 1 test:
- High-risk content (suspicious keywords, multiple links, all-caps) scores ≥ 70 and suggests reject — verifies the rule engine produces correct output

### What was not tested and why
- Frontend component behavior (time constraints; the backend tests provide the most value for this assignment)
- Every possible validation edge case (diminishing returns after the core cases are covered)
- Performance / load testing (not relevant at this stage)

---

## What Would Change in Production

1. **Authentication** — Reviewers would authenticate. Items would record who submitted and who reviewed them.
2. **Reviewer roles** — Separate roles for submitters and reviewers, possibly with escalation.
3. **Item locking** — Prevent two reviewers from acting on the same item simultaneously (optimistic locking or a `locked_by` field).
4. **Audit log** — Record every state change with timestamp, actor, and note.
5. **Pagination with cursors** — Keyset pagination for large queues to avoid offset performance degradation.
6. **Rate limiting** — On submission endpoints to prevent abuse.
7. **Stronger indexing** — Profile real query patterns and add indexes accordingly.
8. **External moderation** — Replace the heuristic with an ML service or third-party API.
9. **Async heuristic processing** — If moderation becomes slow, run it as a background job using Laravel Queues.
10. **Docker Compose** — Standardized development environment for the team.
11. **Monitoring and logging** — Structured logs, error tracking (Sentry), and performance monitoring.
12. **Accessibility** — Full WCAG 2.1 compliance on the frontend.
13. **Real-time updates** — WebSocket or SSE so reviewers see new items without refreshing.
