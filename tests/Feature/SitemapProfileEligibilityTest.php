<?php

namespace Tests\Feature;

use App\Services\SitemapBuilder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Profile URLs are only submitted for members who have done something. */
final class SitemapProfileEligibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel()) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    private function member(string $handle): int
    {
        return (int) DB::table('users')->insertGetId([
            'username' => $handle, 'email' => $handle.'@example.test', 'password' => 'x', 'created_at' => now(),
        ]);
    }

    public function test_a_profile_with_activity_is_in_and_one_without_is_out(): void
    {
        $this->assertSame(1, SitemapBuilder::PROFILE_MIN_ACTIVITY);

        $active = $this->member('profile-active');
        $silent = $this->member('profile-silent');
        $hiddenOnly = $this->member('profile-hidden-only');

        $question = (int) DB::table('questions')->insertGetId([
            'title' => 'Profile eligibility thread', 'slug' => 'profile-eligibility-thread',
            'body' => 'Profile eligibility body text.', 'user_id' => $active,
            'audience' => 'public', 'published_at' => now(), 'created_at' => now(),
        ]);

        DB::table('answers')->insert([
            'question_id' => $question, 'user_id' => $active,
            'body' => 'One answer is enough.', 'audience' => 'public',
            'published_at' => now(), 'created_at' => now(),
        ]);

        DB::table('answers')->insert([
            'question_id' => $question, 'user_id' => $hiddenOnly,
            'body' => 'Hidden answer.', 'audience' => 'public',
            'published_at' => now(), 'created_at' => now(), 'hidden_at' => now(),
        ]);

        $xml = app(SitemapBuilder::class)->users();

        $this->assertStringContainsString('/user/profile-active', $xml);
        $this->assertStringNotContainsString('/user/profile-silent', $xml);
        $this->assertStringNotContainsString('/user/profile-hidden-only', $xml);
    }
}
