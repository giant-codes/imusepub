<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * /people sorted on derived selectSub counts, which forces the subqueries to be evaluated for
 * every candidate row and cannot use an index. Materialise them so the ORDER BY is on columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'question_count')) {
                $table->unsignedInteger('question_count')->default(0);
            }
            if (! Schema::hasColumn('users', 'answer_count')) {
                $table->unsignedInteger('answer_count')->default(0);
            }
        });
        Schema::table('users', function (Blueprint $table) {
            $table->index(['question_count', 'answer_count'], 'users_directory_counts_index');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_directory_counts_index');
            $table->dropColumn(['question_count', 'answer_count']);
        });
    }
};
