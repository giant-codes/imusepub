<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * The activity popup and the ad rotation payload used to be inlined into every response (tens of
 * KB per request). They are now fetched from two small cacheable JSON endpoints, while the popup's
 * <aside> stays server-rendered as the no-JS fallback.
 */
final class ActivityPayloadEndpointTest extends TestCase
{
    private const EXTRA_THREADS = 25;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://localhost', 'quesvi.indexing' => true]);
        URL::forceRootUrl('http://localhost');
        DB::beginTransaction();

        $userId = (int) DB::table('users')->insertGetId([
            'username' => 'payload-fixture', 'email' => 'payload@example.test', 'password' => 'x',
            'email_verified_at' => now(), 'created_at' => now(),
        ]);

        DB::table('user_profile_details')->insertOrIgnore([
            'user_id' => $userId, 'country_code' => 'GB', 'account_status' => 'active',
        ]);

        // Enough recent activity that the popup pool can exceed the endpoint's cap.
        for ($i = 0; $i < self::EXTRA_THREADS; $i++) {
            $questionId = (int) DB::table('questions')->insertGetId([
                'title' => 'Payload fixture thread '.$i, 'slug' => 'payload-fixture-'.$i,
                'body' => str_repeat('Payload fixture body long enough not to be thin. ', 4),
                'user_id' => $userId, 'audience' => 'public',
                'published_at' => now()->subMinutes($i), 'created_at' => now()->subMinutes($i),
            ]);

            DB::table('answers')->insert([
                'question_id' => $questionId, 'user_id' => $userId,
                'body' => 'Payload fixture answer '.$i.' body text.', 'audience' => 'public',
                'published_at' => now()->subMinutes($i), 'created_at' => now()->subMinutes($i),
            ]);
        }
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel()) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    public function test_the_popup_endpoint_is_json_capped_and_trimmed(): void
    {
        $response = $this->getJson('/api/activity-popup.json')->assertOk();

        $this->assertStringContainsString('max-age=60', (string) $response->headers->get('Cache-Control'));

        $payload = $response->json();
        $this->assertIsArray($payload['events'] ?? null);
        $this->assertIsArray($payload['options'] ?? null);
        $this->assertLessThanOrEqual(20, count($payload['events']));

        $allowed = ['key', 'username', 'country', 'flagUrl', 'action', 'actionIcon', 'title', 'topic', 'time', 'datetime', 'url'];

        foreach ($payload['events'] as $event) {
            $this->assertSame([], array_diff(array_keys($event), $allowed), 'the endpoint must only ship fields the popup reads');
            $this->assertSame([], array_diff(['key', 'username', 'action', 'url', 'time'], array_keys($event)));
        }
    }

    public function test_the_ad_rotation_endpoint_is_json_and_cacheable(): void
    {
        $response = $this->getJson('/api/ad-rotations.json?placements=homepage_feed')->assertOk();

        $this->assertStringContainsString('max-age=60', (string) $response->headers->get('Cache-Control'));
        $this->assertIsArray($response->json());
    }

    public function test_the_payload_carries_one_window_label_only_inside_options(): void
    {
        $body = (string) $this->getJson('/api/activity-popup.json')->assertOk()->getContent();

        $this->assertSame(1, substr_count($body, '"windowLabel"'), 'the label belongs in options only');
        $this->assertSame(1, substr_count($body, 'windowLabel'), 'no duplicate top-level copy');
    }

    public function test_a_thread_page_ships_the_payload_urls_instead_of_inline_json(): void
    {
        $html = (string) $this->get('/payload-fixture-0')->assertOk()->getContent();

        $this->assertStringNotContainsString('window.darkQuoraActivityPopup =', $html);
        $this->assertStringNotContainsString('id="dq-ad-rotations"', $html);
        $this->assertStringContainsString('data-activity-popup-url', $html);
    }
}
