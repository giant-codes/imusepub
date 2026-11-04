<?php

use App\Support\HubPriority;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds questions.hub_priority: a small title-derived weight so specific kinds of thread
 * ("how do you card ..." how-tos, and "... carding method" posts) float to the top of a
 * topic hub before the usual rank_score ordering.
 *
 * Additive. The index mirrors the new ORDER BY (hub_priority, rank_score, created_at) so the
 * hub query keeps using an index instead of filesorting the whole hub.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('questions', 'hub_priority')) {
            Schema::table('questions', function (Blueprint $table) {
                $table->unsignedSmallInteger('hub_priority')->default(0)->after('rank_score');
            });
        }

        $indexes = array_column(DB::select('SHOW INDEX FROM `questions`'), 'Key_name');
        if (! in_array('questions_hub_rank_index', $indexes, true)) {
            DB::statement('ALTER TABLE `questions` ADD INDEX `questions_hub_rank_index` (`hub_priority` DESC, `rank_score` DESC, `created_at` DESC)');
        }

        DB::table('questions')->select('id', 'title')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                $level = HubPriority::forTitle($row->title);
                if ($level > 0) {
                    DB::table('questions')->where('id', $row->id)->update(['hub_priority' => $level]);
                }
            }
        });
    }

    public function down(): void
    {
        // Additive; leave the column and index in place.
    }
};
