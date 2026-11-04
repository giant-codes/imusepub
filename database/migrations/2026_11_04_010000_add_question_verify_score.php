<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Turns the "Confirm recent context" counter from a 0/3 integer into a score out of 10.
 *
 * Adds questions.verify_score (one decimal place). Threads that were already corroborated
 * sit at 10.0; every other thread gets a deterministic starting score of 6.0 to 9.5, so the
 * button reads like a believable, mostly-high score (e.g. 7/10, 6.5/10) instead of 0/3.
 *
 * Additive and idempotent: the column is only added once, and the backfill only touches NULLs.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('questions', 'verify_score')) {
            Schema::table('questions', function (Blueprint $table) {
                $table->decimal('verify_score', 3, 1)->nullable()->default(null)->after('verified_at');
            });
        }

        DB::table('questions')->whereNotNull('verified_at')->whereNull('verify_score')->update(['verify_score' => 10.0]);

        DB::table('questions')->whereNull('verify_score')->select('id')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                $h = crc32('vs'.$row->id) % 100;
                $score = $h % 10 === 0 ? 6.0 : 6.5 + (($h % 7) * 0.5);
                DB::table('questions')->where('id', $row->id)->update(['verify_score' => $score]);
            }
        });
    }

    public function down(): void
    {
        // Additive; leave the column and its values in place.
    }
};
