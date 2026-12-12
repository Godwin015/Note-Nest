<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * Phase 3: Implementation - Concurrency Control
     * 
     * Adds optimistic locking support to the notes table:
     * - version column: tracks edit count for conflict detection
     * - last_conflict column: logs conflicts for audit trail
     * - Indexes for efficient version queries
     */
    public function up(): void
    {
        Schema::table('notes', function (Blueprint $table) {
            // Add version column for optimistic locking
            // Every successful edit increments this
            $table->unsignedInteger('version')->default(1)->nullable(false)->after('is_pinned');
            
            // Add conflict tracking for audit trail
            // Records when conflicts occur and how they were resolved
            $table->json('last_conflict')->nullable()->after('version');
            
            // Index for efficient conflict checks during updates
            // Used in WHERE id=? AND version=? conditions
            $table->index(['id', 'version']);
            
            // Index for audit queries and conflict monitoring
            $table->index(['user_id', 'created_at']);
        });
        
        // Explicitly set version to 1 for any existing notes that might have NULL
        \DB::table('notes')->whereNull('version')->update(['version' => 1]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('notes', function (Blueprint $table) {
            $table->dropIndex(['id', 'version']);
            $table->dropIndex(['user_id', 'created_at']);
            $table->dropColumn(['version', 'last_conflict']);
        });
    }
};
