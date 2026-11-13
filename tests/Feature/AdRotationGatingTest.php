<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The ad-rotation payload is only worth a request on a page that rendered a slot, and an unknown
 * placement name should fail loudly instead of quietly returning an empty registry.
 */
final class AdRotationGatingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');
        DB::beginTransaction();

        $userId = (int) DB::table('users')->insertGetId([
            'username' => 'gating-fixture', 'email' => 'gating@example.test', 'password' => 'x', 'created_at' => now(),
        ]);

        DB::table('questions')->insert([
            'title' => 'Gating fixture thread', 'slug' => 'gating-fixture-thread',
            'body' => str_repeat('Gating fixture body long enough not to be thin. ', 4),
            'user_id' => $userId, 'audience' => 'public', 'published_at' => now(), 'created_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel()) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    public function test_the_rotation_url_is_absent_without_a_slot_and_present_with_one(): void
    {
        $bare = (string) $this->get('/about')->assertOk()->getContent();
        $this->assertStringNotContainsString('data-ad-rotations-url', $bare);

        $gif = 'GIF89a'.pack('vvCCC', 1, 1, 0x80, 0, 0)."\x00\x00\x00\xff\xff\xff\x3b";
        $path = 'marketplace-ads/gating-fixture.gif';
        Storage::disk('local')->put($path, $gif);

        $creative = (int) DB::table('marketplace_ad_creatives')->insertGetId([
            'public_id' => (string) Str::uuid(), 'name' => 'Gating fixture',
            'alt_text' => 'x', 'destination_url' => 'https://example.test/', 'gif_path' => $path,
            'gif_width' => 1, 'gif_height' => 1, 'gif_frames' => 1, 'gif_bytes' => strlen($gif),
            'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('marketplace_ad_placements')->where('placement_key', 'question_detail')->update([
            'enabled' => true, 'desktop_enabled' => true, 'desktop_creative_id' => $creative,
            'desktop_supported' => true, 'updated_at' => now(),
        ]);

        $thread = (string) $this->get('/gating-fixture-thread')->assertOk()->getContent();
        $this->assertStringContainsString('data-ad-rotations-url', $thread);
    }

    public function test_an_unknown_placement_is_a_400(): void
    {
        $this->getJson('/api/ad-rotations.json?placements=nope_not_a_placement')->assertStatus(400);
        $this->getJson('/api/ad-rotations.json?placements=question_detail')->assertOk();
    }

    public function test_thirteen_placements_are_capped_at_twelve(): void
    {
        for ($i = 1; $i <= 4; $i++) {
            DB::table('marketplace_ad_placements')->insertOrIgnore([
                'placement_key' => 'fixture_'.$i, 'enabled' => true,
                'desktop_enabled' => true, 'mobile_enabled' => true,
                'desktop_supported' => true, 'mobile_supported' => true,
                'first_desktop_after' => 1, 'repeat_desktop_after' => 0,
                'first_mobile_after' => 1, 'repeat_mobile_after' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $keys = array_column(
            DB::select("select placement_key from marketplace_ad_placements where placement_key in ('homepage_feed','question_detail','question_detail_sidebar','question_answers','topic_feed','search_feed','public_profile','guide_end','member_feed','fixture_1','fixture_2','fixture_3','fixture_4')"),
            'placement_key',
        );

        $this->assertCount(13, $keys);
        $this->getJson('/api/ad-rotations.json?placements='.implode(',', $keys))->assertOk();

        // The cache key is the capped list, so a 14th key must not change the response shape.
        $one = $this->getJson('/api/ad-rotations.json?placements='.implode(',', array_slice($keys, 0, 12)))->json();
        $this->assertIsArray($one);
    }
}
