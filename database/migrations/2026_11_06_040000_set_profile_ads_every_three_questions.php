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
            ->where('placement_key', 'public_profile')
            ->update([
                'name' => 'Public profile',
                'page_template' => 'After profile header and before sections · every 3 recent questions',
                'first_mobile_after' => 0,
                'first_desktop_after' => 0,
                'repeat_mobile_after' => 3,
                'repeat_desktop_after' => 3,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Preserve the configured profile ad cadence when rolling back.
    }
};
