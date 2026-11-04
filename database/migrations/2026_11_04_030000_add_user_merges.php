<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2b — identity consolidation ledger.
 *
 * `user_merges` records every account folded into another (auditable, reversible by reading it
 * back), and `users.merged_into_user_id` lets a merged account 301 to its target profile.
 *
 * Additive and idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_merges')) {
            Schema::create('user_merges', function (Blueprint $table): void {
                $table->integer('source_user_id')->primary();
                $table->integer('target_user_id');
                $table->string('reason', 40)->default('merged');
                $table->unsignedInteger('source_answer_count')->default(0);
                $table->timestamp('created_at')->useCurrent();
                $table->index('target_user_id', 'user_merges_target_index');
                $table->foreign('source_user_id', 'fk_user_merges_source')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('target_user_id', 'fk_user_merges_target')->references('id')->on('users')->cascadeOnDelete();
            });
        }

        if (! Schema::hasColumn('users', 'merged_into_user_id')) {
            DB::statement('ALTER TABLE `users` ADD COLUMN `merged_into_user_id` INT NULL DEFAULT NULL AFTER `profile_image`');
            DB::statement('ALTER TABLE `users` ADD INDEX `users_merged_into_index` (`merged_into_user_id`)');
        }
    }

    public function down(): void
    {
        // Additive; keep both.
    }
};
