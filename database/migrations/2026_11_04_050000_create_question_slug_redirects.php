<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5a — slug history so a re-derived slug 301s instead of 404ing.
 *
 * `question_slug_redirects` records every retired permalink slug and where it now points.
 * `showBySlug()` falls back to this table and issues a 301. Additive and idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('question_slug_redirects')) {
            return;
        }

        Schema::create('question_slug_redirects', function (Blueprint $table): void {
            $table->string('slug', 191)->primary();
            $table->integer('question_id');
            $table->timestamp('created_at')->useCurrent();
            $table->index('question_id', 'question_slug_redirects_question_index');
        });
    }

    public function down(): void
    {
        // Additive; keep it.
    }
};
