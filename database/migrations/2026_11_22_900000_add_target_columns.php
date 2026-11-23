<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Persistent per-group targets. A redraw writes them once; enforcement then hides the
 * exact excess / unhides the exact shortfall in a single action, so runs converge and a
 * second run moves nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('questions', 'target_answers')) {
            Schema::table('questions', function (Blueprint $t): void {
                $t->unsignedSmallInteger('target_answers')->nullable();
            });
        }
        if (! Schema::hasColumn('answers', 'target_comments')) {
            Schema::table('answers', function (Blueprint $t): void {
                $t->unsignedSmallInteger('target_comments')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach ([['questions', 'target_answers'], ['answers', 'target_comments']] as [$table, $col]) {
            if (Schema::hasColumn($table, $col)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($col));
            }
        }
    }
};
