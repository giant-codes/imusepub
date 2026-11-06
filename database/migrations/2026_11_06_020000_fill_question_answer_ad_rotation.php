<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_ad_placements')
            || ! Schema::hasTable('marketplace_ad_placement_creatives')) {
            return;
        }

        $source = DB::table('marketplace_ad_placements')->where('placement_key', 'question_detail')->first();
        $target = DB::table('marketplace_ad_placements')->where('placement_key', 'question_answers')->first();
        if (! $source || ! $target) {
            return;
        }

        $now = now();
        foreach (['mobile', 'desktop'] as $device) {
            if (! $target->{$device.'_supported'}) {
                continue;
            }

            $hasTargetCreatives = DB::table('marketplace_ad_placement_creatives')
                ->where('placement_id', $target->id)->where('device', $device)->exists();
            if ($hasTargetCreatives) {
                continue;
            }

            $sourceRows = DB::table('marketplace_ad_placement_creatives')
                ->where('placement_id', $source->id)->where('device', $device)
                ->orderBy('sort_order')->orderBy('id')->get(['creative_id', 'sort_order']);

            foreach ($sourceRows as $row) {
                DB::table('marketplace_ad_placement_creatives')->insert([
                    'placement_id' => $target->id,
                    'creative_id' => $row->creative_id,
                    'device' => $device,
                    'sort_order' => $row->sort_order,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $mobileCount = DB::table('marketplace_ad_placement_creatives')->where('placement_id', $target->id)->where('device', 'mobile')->count();
        $desktopCount = DB::table('marketplace_ad_placement_creatives')->where('placement_id', $target->id)->where('device', 'desktop')->count();
        DB::table('marketplace_ad_placements')->where('id', $target->id)->update([
            'enabled' => $mobileCount > 0 || $desktopCount > 0,
            'mobile_enabled' => (bool) $target->mobile_supported && $mobileCount > 0,
            'desktop_enabled' => (bool) $target->desktop_supported && $desktopCount > 0,
            'first_mobile_after' => 3,
            'first_desktop_after' => 3,
            'repeat_mobile_after' => 4,
            'repeat_desktop_after' => 4,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        // Preserve active assignments when rolling this migration back.
    }
};
