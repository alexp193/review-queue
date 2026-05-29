<?php

namespace Tests\Feature;

use App\Enums\ItemStatus;
use App\Models\Item;
use App\Models\ItemReviewEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Feature tests for the Review Queue API.
 *
 * Covers the most important API behaviors:
 *   - Item creation and heuristic integration
 *   - Listing with filtering and search
 *   - Review workflow and state machine enforcement
 *   - Audit trail (review events)
 *   - Database constraints
 *   - Enum usage
 *
 * RefreshDatabase ensures a clean slate for each test.
 * Uses the Postgres test DB (see phpunit.xml) — required for jsonb support.
 */
class ItemTest extends TestCase
{
    use RefreshDatabase;

    // ── Creating items ────────────────────────────────────────────────────────

    public function test_creating_an_item_stores_it_as_pending(): void
    {
        $response = $this->postJson('/api/items', [
            'title'   => 'Test submission',
            'content' => 'This is the full content of the test submission.',
        ]);

        $response->assertStatus(201)
                 ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('items', [
            'title'  => 'Test submission',
            'status' => 'pending',
        ]);
    }

    public function test_creating_an_item_runs_heuristic_and_stores_results(): void
    {
        $response = $this->postJson('/api/items', [
            'title'   => 'Urgent scam alert',
            'content' => 'This is spam. Visit https://example.com/claim and https://example.com/verify now.',
        ]);

        $response->assertStatus(201);

        $data = $response->json('data');
        $this->assertGreaterThan(0, $data['risk_score']);
        $this->assertNotEmpty($data['flags']);
        $this->assertContains($data['suggested_action'], ['review', 'reject']);
    }

    // ── Listing and filtering ─────────────────────────────────────────────────

    public function test_listing_items_supports_status_filter(): void
    {
        Item::factory()->count(2)->create(['status' => 'pending']);
        Item::factory()->create(['status' => 'approved', 'reviewed_at' => now()]);

        $this->getJson('/api/items?status=pending')
             ->assertStatus(200)
             ->assertJsonCount(2, 'data');

        $this->getJson('/api/items?status=approved')
             ->assertStatus(200)
             ->assertJsonCount(1, 'data');

        $this->getJson('/api/items?status=all')
             ->assertStatus(200)
             ->assertJsonPath('meta.total', 3);
    }

    public function test_listing_items_supports_search(): void
    {
        Item::factory()->create(['title' => 'Unique phishing report', 'content' => 'standard content']);
        Item::factory()->create(['title' => 'Normal request', 'content' => 'Contains the phishing keyword in body']);
        Item::factory()->create(['title' => 'Unrelated item', 'content' => 'Nothing special here']);

        $this->getJson('/api/items?search=phishing&status=all')
             ->assertStatus(200)
             ->assertJsonCount(2, 'data');
    }

    // ── Reviewing items ───────────────────────────────────────────────────────

    public function test_reviewing_saves_note_reviewed_at_and_changes_status(): void
    {
        $item = Item::factory()->create(['status' => 'pending']);

        $this->postJson("/api/items/{$item->id}/review", [
            'action' => 'approve',
            'note'   => 'Looks legitimate.',
        ])->assertStatus(200)
          ->assertJsonPath('data.status', 'approved');

        $item->refresh();
        $this->assertEquals('Looks legitimate.', $item->reviewer_note);
        $this->assertNotNull($item->reviewed_at);
    }

    public function test_reviewing_an_already_reviewed_item_returns_409(): void
    {
        $item = Item::factory()->create([
            'status'      => 'approved',
            'reviewed_at' => now(),
        ]);

        $response = $this->postJson("/api/items/{$item->id}/review", ['action' => 'reject']);

        $response->assertStatus(409)
                 ->assertJsonPath('error.code', 'ITEM_ALREADY_REVIEWED')
                 ->assertJsonPath('error.message', 'This item has already been reviewed and cannot be reviewed again.');
    }

    public function test_reviewing_with_invalid_action_returns_422(): void
    {
        $item = Item::factory()->create(['status' => 'pending']);

        $response = $this->postJson("/api/items/{$item->id}/review", ['action' => 'delete']);

        $response->assertStatus(422)
                 ->assertJsonPath('error.code', 'VALIDATION_ERROR')
                 ->assertJsonPath('error.details.action.0', 'The selected action is invalid.');
    }

    // ── Pagination ────────────────────────────────────────────────────────────

    public function test_pagination_metadata_is_returned(): void
    {
        Item::factory()->count(5)->create(['status' => 'pending']);

        $this->getJson('/api/items?status=pending&per_page=2')
             ->assertStatus(200)
             ->assertJsonStructure(['data', 'meta' => ['current_page', 'last_page', 'per_page', 'total']])
             ->assertJsonPath('meta.total', 5)
             ->assertJsonPath('meta.per_page', 2)
             ->assertJsonCount(2, 'data');
    }

    public function test_per_page_is_capped_at_50(): void
    {
        Item::factory()->count(60)->create();

        $response = $this->getJson('/api/items?per_page=500');

        $response->assertOk()
                 ->assertJsonPath('meta.per_page', 50)
                 ->assertJsonCount(50, 'data');
    }

    public function test_invalid_sort_falls_back_safely(): void
    {
        Item::factory()->count(3)->create();

        $response = $this->getJson('/api/items?sort=not_a_real_column');

        $response->assertOk()
                 ->assertJsonStructure([
                     'data',
                     'meta',
                 ]);

        $this->assertCount(3, $response->json('data'));
    }

    // ── Audit trail (review events) ───────────────────────────────────────────

    public function test_reviewing_creates_audit_trail_event(): void
    {
        $item = Item::factory()->create(['status' => 'pending']);

        $this->postJson("/api/items/{$item->id}/review", [
            'action' => 'approve',
            'note'   => 'Approved after review.',
        ])->assertStatus(200);

        // Verify audit trail event was created
        $this->assertDatabaseHas('item_review_events', [
            'item_id'     => $item->id,
            'from_status' => 'pending',
            'to_status'   => 'approved',
        ]);

        $event = ItemReviewEvent::where('item_id', $item->id)->first();
        $this->assertEquals('Approved after review.', $event->reviewer_note);
    }

    public function test_audit_trail_preserves_status_transitions(): void
    {
        $item = Item::factory()->create(['status' => 'pending']);

        $this->postJson("/api/items/{$item->id}/review", [
            'action' => 'reject',
        ])->assertStatus(200);

        $event = ItemReviewEvent::where('item_id', $item->id)->first();
        $this->assertEquals('pending', $event->from_status);
        $this->assertEquals('rejected', $event->to_status);
    }

    // ── Database constraints ──────────────────────────────────────────────────

    public function test_database_enforces_risk_score_range(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);

        DB::table('items')->insert([
            'title'            => 'Test',
            'content'          => 'Test content',
            'status'           => 'pending',
            'risk_score'       => 150, // Over 100
            'suggested_action' => 'review',
            'flags'            => json_encode([]),
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);
    }

    // ── Enum usage ────────────────────────────────────────────────────────────

    public function test_item_model_uses_enum_for_status(): void
    {
        $item = Item::factory()->create(['status' => 'pending']);

        $this->assertInstanceOf(ItemStatus::class, $item->status);
        $this->assertEquals(ItemStatus::PENDING, $item->status);
    }
}
