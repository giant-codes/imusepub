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
            ->where('placement_key', 'member_feed')
            ->update([
                'page_template' => 'Member dashboard · after 2 mobile / 3 desktop posts, then every 5 / 6',
                'first_desktop_after' => 3,
                'repeat_desktop_after' => 6,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Keep the configured dashboard desktop ad cadence when rolling back.
    }
};
