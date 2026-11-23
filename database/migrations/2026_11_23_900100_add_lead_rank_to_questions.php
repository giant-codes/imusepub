<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * §2.2: lead_rank was a correlated subquery selected as an alias and then referenced by the
 * ORDER BY — so it was evaluated for every candidate row. The slug→size map comes from
 * config, so it is materialisable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            if (! Schema::hasColumn('questions', 'lead_rank')) {
                $table->integer('lead_rank')->nullable()->after('engagement_score');
                $table->index('lead_rank', 'questions_lead_rank_index');
            }
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            if (Schema::hasColumn('questions', 'lead_rank')) {
                $table->dropIndex('questions_lead_rank_index');
                $table->dropColumn('lead_rank');
            }
        });
    }
};
