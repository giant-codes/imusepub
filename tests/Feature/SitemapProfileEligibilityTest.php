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

    public function test_profiles_with_any_activity_are_in_and_silent_or_hidden_only_profiles_are_out(): void
    {
        $this->assertSame(1, SitemapBuilder::PROFILE_MIN_ACTIVITY);

        $questionAuthor = $this->member('profile-question-author');
        $answerAuthor = $this->member('profile-answer-author');
        $replyAuthor = $this->member('profile-reply-author');
        $silent = $this->member('profile-silent');
        $hiddenOnly = $this->member('profile-hidden-only');

        $question = (int) DB::table('questions')->insertGetId([
            'title' => 'Profile eligibility thread', 'slug' => 'profile-eligibility-thread',
            'body' => 'Profile eligibility body text.', 'user_id' => $questionAuthor,
            'audience' => 'public', 'published_at' => now(), 'created_at' => now(),
        ]);

        $answer = (int) DB::table('answers')->insertGetId([
            'question_id' => $question, 'user_id' => $answerAuthor,
            'body' => 'One answer is enough.', 'audience' => 'public',
            'published_at' => now(), 'created_at' => now(),
        ]);

        DB::table('answer_comments')->insert([
            'answer_id' => $answer, 'user_id' => $replyAuthor,
            'body' => 'One reply is enough.', 'created_at' => now(),
        ]);

        DB::table('answers')->insert([
            'question_id' => $question, 'user_id' => $hiddenOnly,
            'body' => 'Hidden answer.', 'audience' => 'public',
            'published_at' => now(), 'created_at' => now(), 'hidden_at' => now(),
        ]);

        $xml = app(SitemapBuilder::class)->users();

        $this->assertStringContainsString('/user/profile-question-author', $xml);
        $this->assertStringContainsString('/user/profile-answer-author', $xml);
        $this->assertStringContainsString('/user/profile-reply-author', $xml);
        $this->assertStringNotContainsString('/user/profile-silent', $xml);
        $this->assertStringNotContainsString('/user/profile-hidden-only', $xml);
    }
}
