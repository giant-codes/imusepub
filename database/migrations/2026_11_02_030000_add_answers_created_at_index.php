<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The community activity feed reads the newest answers in a time window:
 *
 *   WHERE created_at >= ? ORDER BY created_at DESC LIMIT n
 *
 * `answer_comments` and `questions` already index created_at; `answers` did not, so a
 * cold read of the 126k-row table cost ~17s and the popup feed had to scan + filesort.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('answers')) {
            return;
        }
        if (! Schema::hasIndex('answers', 'answers_created_at_index')) {
            Schema::table('answers', function (Blueprint $table) {
                $table->index('created_at', 'answers_created_at_index');
            });
        }
    }

    public function down(): void
    {
        // Additive; leave the index in place.
    }
};
