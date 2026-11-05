<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5b — visibility support.
 *
 * Hiding is done with the existing nullable `hidden_at` column (already present and indexed on
 * questions/answers), so nothing is deleted and every step is reversible by clearing it.
 * Two gaps: `answer_comments.hidden_at` has no index, and truncated bodies need a shadow column.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('answer_comments', 'hidden_at')) {
            $has = array_filter(DB::select('SHOW INDEX FROM answer_comments'), static fn ($i) => $i->Column_name === 'hidden_at');
            if ($has === []) {
                DB::statement('ALTER TABLE `answer_comments` ADD INDEX `answer_comments_hidden_index` (`hidden_at`)');
            }
        }

        if (! Schema::hasColumn('answers', 'body_orig')) {
            DB::statement('ALTER TABLE `answers` ADD COLUMN `body_orig` TEXT NULL DEFAULT NULL AFTER `body`');
        }
    }

    public function down(): void
    {
        // Additive; keep both.
    }
};
