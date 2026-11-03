<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Question likes had the same ceiling as replies: question_likes is keyed on
 * (user_id, question_id), so an imported question could never show more likes than
 * there are account rows. Answers and replies already carry a historical like
 * baseline, so this adds the matching table for questions.
 *
 * Purely additive: native question_likes remains the source of truth for real
 * clicks and the baseline is added on top at read time.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('historical_question_like_baselines')) {
            Schema::create('historical_question_like_baselines', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->integer('question_id')->unique('historical_question_baseline_target');
                $table->unsignedInteger('like_count');
                $table->timestamp('imported_at')->useCurrent();
                $table->foreign('question_id')->references('id')->on('questions')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        // Additive release: keep the baselines.
    }
};
