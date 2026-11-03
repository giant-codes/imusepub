<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Marks a reply body as having passed the allowlist sanitizer.
     *
     * Replies historically rendered with `{{ }}` (escaped), so markup was shown verbatim.
     * They now render raw like answers, which means every existing row needs sanitizing
     * once. NULL means "not yet done": rendered lazily and persisted, bulk-filled by
     * `seo:sanitize-replies`.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('answer_comments', 'sanitized_at')) {
            DB::statement('ALTER TABLE `answer_comments` ADD COLUMN `sanitized_at` TIMESTAMP NULL DEFAULT NULL');
            DB::statement('ALTER TABLE `answer_comments` ADD INDEX `answer_comments_sanitized_at_index` (`sanitized_at`)');
        }
    }

    public function down(): void
    {
        // Additive; leave the column and index in place.
    }
};
