<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $placements = DB::table('marketplace_ad_placements')
            ->whereIn('placement_key', ['public_profile', 'topic_feed'])
            ->get(['id', 'placement_key']);

        foreach ($placements as $placement) {
            $timing = $placement->placement_key === 'public_profile'
                ? [
                    'first_mobile_after' => 0,
                    'first_desktop_after' => 0,
                    'repeat_mobile_after' => 4,
                    'repeat_desktop_after' => 4,
                ]
                : [
                    'first_mobile_after' => 2,
                    'repeat_mobile_after' => 4,
                ];

            DB::table('marketplace_ad_placements')->where('id', $placement->id)->update($timing);
        }
    }

    public function down(): void
    {
        // Keep the intentional placement cadence when rolling back.
    }
};
