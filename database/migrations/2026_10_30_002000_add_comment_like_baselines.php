<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reply likes had no historical baseline equivalent. Answer likes already carry
 * historical_answer_like_baselines, and the reply count query only counted native
 * comment_likes rows, so every imported reply rendered as zero likes.
 *
 * This adds the matching table so replies can carry a historical like floor the
 * same way answers do. Purely additive: native comment_likes stays the source of
 * truth for real clicks, and the baseline is added on top at read time.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('historical_comment_like_baselines')) {
            Schema::create('historical_comment_like_baselines', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->integer('comment_id')->unique('historical_comment_baseline_target');
                $table->unsignedInteger('like_count');
                $table->timestamp('imported_at')->useCurrent();
                $table->foreign('comment_id')->references('id')->on('answer_comments')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        // Additive release: keep the baselines rather than discarding them.
    }
};
