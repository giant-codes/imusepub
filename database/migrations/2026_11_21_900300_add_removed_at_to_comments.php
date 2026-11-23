<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Soft-delete marker for comments. INPLACE/LOCK=NONE so the 7M-row table is not
 * copied; MariaDB 10.4 supports both for ADD COLUMN and ADD INDEX.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('answer_comments', 'removed_at')) {
            DB::statement('ALTER TABLE answer_comments ADD COLUMN removed_at TIMESTAMP NULL, ALGORITHM=INPLACE, LOCK=NONE');
        }

        $hasIndex = collect(DB::select('SHOW INDEX FROM answer_comments'))->pluck('Key_name')->contains('answer_comments_removed');
        if (! $hasIndex) {
            DB::statement('ALTER TABLE answer_comments ADD INDEX answer_comments_removed (removed_at), ALGORITHM=INPLACE, LOCK=NONE');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('answer_comments', 'removed_at')) {
            DB::statement('ALTER TABLE answer_comments DROP INDEX answer_comments_removed, DROP COLUMN removed_at');
        }
    }
};
