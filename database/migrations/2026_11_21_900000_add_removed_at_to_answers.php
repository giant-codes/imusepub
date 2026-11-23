<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Soft-delete marker for answers. Nothing is ever hard-deleted; the archive retrofit
 * hides answers by stamping removed_at. Combined with hidden_at so every existing
 * `hidden_at IS NULL` read path is automatically correct.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('answers', 'removed_at')) {
            Schema::table('answers', function (Blueprint $table): void {
                $table->timestamp('removed_at')->nullable()->after('hidden_at');
                $table->index(['question_id', 'removed_at'], 'answers_question_removed');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('answers', 'removed_at')) {
            Schema::table('answers', function (Blueprint $table): void {
                $table->dropIndex('answers_question_removed');
                $table->dropColumn('removed_at');
            });
        }
    }
};
