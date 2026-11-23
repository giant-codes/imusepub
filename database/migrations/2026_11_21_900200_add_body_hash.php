<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MD5 of the normalised body, so duplicate detection is an indexed GROUP BY rather
 * than COUNT(DISTINCT LOWER(TRIM(body))) over millions of rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['answers', 'answer_comments'] as $table) {
            if (! Schema::hasColumn($table, 'body_hash')) {
                Schema::table($table, function (Blueprint $t) use ($table): void {
                    $t->char('body_hash', 32)->nullable();
                    $t->index('body_hash', $table.'_body_hash');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['answers', 'answer_comments'] as $table) {
            if (Schema::hasColumn($table, 'body_hash')) {
                Schema::table($table, function (Blueprint $t) use ($table): void {
                    $t->dropIndex($table.'_body_hash');
                    $t->dropColumn('body_hash');
                });
            }
        }
    }
};
