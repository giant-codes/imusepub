<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * §2: materialise engagement_score. It was computed as a correlated subquery, and ordering
 * on a derived column forces MySQL to evaluate the whole SELECT list across the candidate set
 * before LIMIT — which is what made the landing page slow.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            if (! Schema::hasColumn('questions', 'engagement_score')) {
                $table->integer('engagement_score')->default(0)->after('rank_score');
                $table->index('engagement_score', 'questions_engagement_score_index');
            }
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            if (Schema::hasColumn('questions', 'engagement_score')) {
                $table->dropIndex('questions_engagement_score_index');
                $table->dropColumn('engagement_score');
            }
        });
    }
};
