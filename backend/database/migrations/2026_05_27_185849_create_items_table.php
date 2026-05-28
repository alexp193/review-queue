<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Indexes chosen to cover the two main access patterns:
     *   1. Queue view: WHERE status = ? ORDER BY created_at  →  (status, created_at)
     *   2. Risk-score sort: ORDER BY risk_score              →  (risk_score)
     */
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255);
            $table->text('content');

            // String columns instead of Postgres native enums so we can
            // add new values later without a schema migration.
            $table->string('status')->default('pending');          // pending|approved|rejected
            $table->string('suggested_action')->default('review'); // approve|review|reject

            // Heuristic output — set on creation, never changed afterwards.
            $table->integer('risk_score')->default(0);
            $table->jsonb('flags')->default('[]');

            // Review fields — only populated when status changes.
            $table->text('reviewer_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();

            $table->timestamps();

            // Index for the main queue query: pending items ordered by submission time.
            $table->index(['status', 'created_at']);

            // Index for risk-score sorting (common in moderation UIs).
            $table->index('risk_score');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
