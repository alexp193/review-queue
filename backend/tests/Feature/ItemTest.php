<?php

namespace Tests\Feature;

use App\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature tests for the Review Queue API.
 *
 * Covers the most important API behaviors:
 *   - Item creation and heuristic integration
 *   - Listing with filtering and search
 *   - Review workflow and state machine enforcement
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

    public function test_reviewing_an_already_reviewed_item_returns_422(): void
    {
        $item = Item::factory()->create([
            'status'      => 'approved',
            'reviewed_at' => now(),
        ]);

        $this->postJson("/api/items/{$item->id}/review", ['action' => 'reject'])
             ->assertStatus(422)
             ->assertJsonFragment(['message' => 'This item has already been reviewed and cannot be reviewed again.']);
    }

    public function test_reviewing_with_invalid_action_returns_422(): void
    {
        $item = Item::factory()->create(['status' => 'pending']);

        $this->postJson("/api/items/{$item->id}/review", ['action' => 'delete'])
             ->assertStatus(422)
             ->assertJsonValidationErrors(['action']);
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
}
