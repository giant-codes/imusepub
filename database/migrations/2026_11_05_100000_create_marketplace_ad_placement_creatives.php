<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_ad_placement_creatives')) {
            Schema::create('marketplace_ad_placement_creatives', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('placement_id');
                $table->unsignedBigInteger('creative_id');
                $table->string('device', 8);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
                $table->foreign('placement_id', 'marketplace_ad_pc_placement_fk')->references('id')->on('marketplace_ad_placements')->cascadeOnDelete();
                $table->foreign('creative_id', 'marketplace_ad_pc_creative_fk')->references('id')->on('marketplace_ad_creatives')->cascadeOnDelete();
                $table->unique(['placement_id', 'device', 'creative_id'], 'marketplace_ad_pc_unique');
                $table->index(['placement_id', 'device', 'sort_order'], 'marketplace_ad_pc_rotation_index');
            });

            $now = now();
            foreach (DB::table('marketplace_ad_placements')->get() as $placement) {
                foreach (['mobile', 'desktop'] as $device) {
                    $creativeIds = [];
                    if ($placement->{$device.'_supported'} && $placement->{$device.'_creative_id'}) {
                        $creativeIds[] = (int) $placement->{$device.'_creative_id'};
                    }

                    foreach (array_values(array_unique($creativeIds)) as $sortOrder => $creativeId) {
                        DB::table('marketplace_ad_placement_creatives')->insert([
                            'placement_id' => $placement->id,
                            'creative_id' => $creativeId,
                            'device' => $device,
                            'sort_order' => $sortOrder,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        // Preserve ad rotations and uploaded assets when rolling back.
    }
};
