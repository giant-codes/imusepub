<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $placementId = DB::table('marketplace_ad_placements')
            ->where('placement_key', 'homepage_feed')
            ->value('id');

        if (!$placementId) {
            return;
        }

        DB::table('marketplace_ad_placements')->where('id', $placementId)->update([
            'first_desktop_after' => 6,
            'repeat_desktop_after' => 18,
        ]);
    }

    public function down(): void
    {
        // Keep the row-aligned placement timing when rolling back.
    }
};
