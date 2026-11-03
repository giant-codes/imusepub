<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Covering indexes for the /people directory.
     *
     * The directory filters on `published_at IS NOT NULL AND hidden_at IS NULL` and
     * counts answers per user both by `user_id` and by `question_id`. Without a covering
     * index MariaDB resolves the row by primary key for every candidate, which on this
     * dataset (126k answers, 16M buffer pool) meant 120k+ random reads and a ~197s page.
     * With these two indexes the same queries are index-only and run in about a second.
     *
     * Both are additive and guarded so re-running is safe.
     */
    public function up(): void
    {
        $answers = array_column(DB::select('SHOW INDEX FROM `answers`'), 'Key_name');

        if (! in_array('answers_directory_cover', $answers, true)) {
            DB::statement('ALTER TABLE `answers` ADD INDEX `answers_directory_cover` (`user_id`, `published_at`, `hidden_at`, `question_id`)');
        }

        if (! in_array('answers_directory_cover_question', $answers, true)) {
            DB::statement('ALTER TABLE `answers` ADD INDEX `answers_directory_cover_question` (`question_id`, `published_at`, `hidden_at`, `user_id`)');
        }

        $questions = array_column(DB::select('SHOW INDEX FROM `questions`'), 'Key_name');

        if (! in_array('questions_directory_cover', $questions, true)) {
            DB::statement('ALTER TABLE `questions` ADD INDEX `questions_directory_cover` (`user_id`, `published_at`, `hidden_at`)');
        }
    }

    public function down(): void
    {
        // Additive; leave the indexes in place.
    }
};
