<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        foreach ([
            'homepage_feed' => [
                'name' => 'Homepage question feed',
                'page_template' => 'Public landing · after 2 mobile / 6 desktop questions',
                'first_mobile_after' => 2,
                'first_desktop_after' => 6,
                'repeat_mobile_after' => 5,
                'repeat_desktop_after' => 9,
            ],
            'member_feed' => [
                'name' => 'Member discussion feed',
                'page_template' => 'Member dashboard · after 2 mobile / 6 desktop questions',
                'first_mobile_after' => 2,
                'first_desktop_after' => 6,
                'repeat_mobile_after' => 5,
                'repeat_desktop_after' => 9,
            ],
            'question_answers' => [
                'name' => 'Question detail · answer groups',
                'page_template' => 'Public discussion · after 3 answers, then every 4',
                'first_mobile_after' => 3,
                'first_desktop_after' => 3,
                'repeat_mobile_after' => 4,
                'repeat_desktop_after' => 4,
            ],
        ] as $key => $settings) {
            DB::table('marketplace_ad_placements')
                ->where('placement_key', $key)
                ->update($settings + ['updated_at' => $now]);
        }

        DB::table('marketplace_ad_placements')->insertOrIgnore([
            'placement_key' => 'question_detail',
            'name' => 'Question detail · main content',
            'page_template' => 'Before question on mobile · below question on desktop',
            'enabled' => false,
            'mobile_supported' => true,
            'desktop_supported' => true,
            'mobile_enabled' => true,
            'desktop_enabled' => true,
            'shared_enabled' => true,
            'first_mobile_after' => 0,
            'first_desktop_after' => 0,
            'repeat_mobile_after' => 0,
            'repeat_desktop_after' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        // Keep ad placements and their assignments intact when rolling back.
    }
};
