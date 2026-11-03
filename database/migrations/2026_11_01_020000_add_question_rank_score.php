<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Denormalised hub ranking score.
     *
     * `questions` has no `topic_id` — topics live in the `question_topics` pivot, and a
     * question averages 2 of them (max 6), so a single `topic_id` column would hide threads
     * from every hub but their first. The pivot already carries
     * `question_topics_topic_id_question_id_index`, so the hub query resolves the topic
     * cheaply and only needs an ordering index on this table.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('questions', 'rank_score')) {
            DB::statement('ALTER TABLE `questions` ADD COLUMN `rank_score` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `hidden_at`');
        }

        $indexes = array_column(DB::select('SHOW INDEX FROM `questions`'), 'Key_name');
        if (! in_array('questions_rank_hub_index', $indexes, true)) {
            DB::statement('ALTER TABLE `questions` ADD INDEX `questions_rank_hub_index` (`rank_score` DESC, `created_at` DESC)');
        }
    }

    public function down(): void
    {
        // Additive; leave the column and index in place.
    }
};
