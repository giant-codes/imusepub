<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The activity feed asks, on every window it tries:
 *
 *   WHERE created_at >= ? ORDER BY created_at DESC LIMIT n
 *
 * `answer_comments` only carried (answer_id, parent_id, created_at, id), which cannot
 * serve that range + order, so MariaDB fell back to `Using filesort` over 3.75M rows
 * (~5.2s). `answers` had no created_at index at all. Both get a leading-colour index.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            ['answer_comments', 'answer_comments_activity_created_at_index'],
            ['answers', 'answers_activity_created_at_index'],
        ] as [$table, $index]) {
            if (! Schema::hasTable($table) || Schema::hasIndex($table, $index)) {
                continue;
            }
            Schema::table($table, function (Blueprint $blueprint) use ($index) {
                $blueprint->index('created_at', $index);
            });
        }
    }

    public function down(): void
    {
        // Additive; leave the indexes in place.
    }
};
