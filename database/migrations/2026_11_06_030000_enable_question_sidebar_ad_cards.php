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

        DB::transaction(function (): void {
            $source = DB::table('marketplace_ad_placements')->where('placement_key', 'question_detail')->first();
            $target = DB::table('marketplace_ad_placements')->where('placement_key', 'question_detail_sidebar')->first();
            if (! $source || ! $target) {
                return;
            }

            $now = now();
            foreach (['mobile', 'desktop'] as $device) {
                $targetIds = DB::table('marketplace_ad_placement_creatives')
                    ->where('placement_id', $target->id)
                    ->where('device', $device)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->pluck('creative_id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();
                $sourceRows = DB::table('marketplace_ad_placement_creatives')
                    ->where('placement_id', $source->id)
                    ->where('device', $device)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get(['creative_id']);
                $sortOrder = (int) DB::table('marketplace_ad_placement_creatives')
                    ->where('placement_id', $target->id)
                    ->where('device', $device)
                    ->max('sort_order');

                foreach ($sourceRows as $row) {
                    $creativeId = (int) $row->creative_id;
                    if (in_array($creativeId, $targetIds, true) || count($targetIds) >= 10) {
                        continue;
                    }
                    $sortOrder++;
                    DB::table('marketplace_ad_placement_creatives')->insert([
                        'placement_id' => $target->id,
                        'creative_id' => $creativeId,
                        'device' => $device,
                        'sort_order' => $sortOrder,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $targetIds[] = $creativeId;
                }
            }

            $mobileIds = DB::table('marketplace_ad_placement_creatives')
                ->where('placement_id', $target->id)->where('device', 'mobile')
                ->orderBy('sort_order')->orderBy('id')->pluck('creative_id')->all();
            $desktopIds = DB::table('marketplace_ad_placement_creatives')
                ->where('placement_id', $target->id)->where('device', 'desktop')
                ->orderBy('sort_order')->orderBy('id')->pluck('creative_id')->all();

            DB::table('marketplace_ad_placements')->where('id', $target->id)->update([
                'name' => 'Question detail · card ads',
                'page_template' => 'Above Read next and sidebar cards · phones and desktop',
                'enabled' => count($mobileIds) > 0 || count($desktopIds) > 0,
                'mobile_supported' => true,
                'desktop_supported' => true,
                'mobile_enabled' => count($mobileIds) > 0,
                'desktop_enabled' => count($desktopIds) > 0,
                'mobile_creative_id' => $mobileIds[0] ?? null,
                'desktop_creative_id' => $desktopIds[0] ?? null,
                'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        // Preserve assignments and mobile availability when rolling back.
    }
};
