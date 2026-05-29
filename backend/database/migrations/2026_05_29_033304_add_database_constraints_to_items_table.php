<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Add CHECK constraints for data integrity
        DB::statement("ALTER TABLE items ADD CONSTRAINT items_status_check CHECK (status IN ('pending', 'approved', 'rejected'))");
        DB::statement("ALTER TABLE items ADD CONSTRAINT items_suggested_action_check CHECK (suggested_action IN ('approve', 'review', 'reject'))");
        DB::statement("ALTER TABLE items ADD CONSTRAINT items_risk_score_check CHECK (risk_score >= 0 AND risk_score <= 100)");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("ALTER TABLE items DROP CONSTRAINT IF EXISTS items_status_check");
        DB::statement("ALTER TABLE items DROP CONSTRAINT IF EXISTS items_suggested_action_check");
        DB::statement("ALTER TABLE items DROP CONSTRAINT IF EXISTS items_risk_score_check");
    }
};
