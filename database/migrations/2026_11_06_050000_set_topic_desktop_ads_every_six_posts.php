<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_ad_placements')) {
            return;
        }

        DB::table('marketplace_ad_placements')
            ->where('placement_key', 'topic_feed')
            ->update([
                'name' => 'Relevant topic feed',
                'page_template' => 'Topic page · every 2 mobile / 6 desktop posts, then every 4 / 6',
                'first_desktop_after' => 6,
                'repeat_desktop_after' => 6,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Keep the configured desktop topic ad cadence when rolling back.
    }
};
