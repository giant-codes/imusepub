<?php

namespace Tests\Feature;

use App\Services\ContentAccess;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 0.3: a moderator clearing hidden_at must not resurrect a realism-hidden answer.
 * removed_at is authoritative for rendering.
 */
final class ArchiveModerationUnhideTest extends TestCase
{
    public function test_clearing_hidden_at_does_not_resurrect_a_removed_answer(): void
    {
        $author = (int) DB::table('users')->insertGetId([
            'username' => 'modauthor', 'email' => 'mod@example.test', 'password' => bcrypt('x'),
            'email_verified_at' => now()->subDays(200), 'created_at' => now()->subDays(200), 'signup_source' => 'password',
        ]);
        $qid = (int) DB::table('questions')->insertGetId([
            'user_id' => $author, 'title' => 'Moderation unhide question', 'slug' => 'moderation-unhide-question',
            'body' => str_repeat('Body. ', 25), 'audience' => 'public',
            'created_at' => now()->subHours(5), 'updated_at' => now()->subHours(5), 'published_at' => now()->subHours(5),
        ]);

        $ids = [];
        foreach ([1, 2] as $n) {
            $ids[$n] = (int) DB::table('answers')->insertGetId([
                'question_id' => $qid, 'user_id' => $author, 'body' => 'Answer '.$n.' '.str_repeat('x', 80),
                'audience' => 'public', 'created_at' => now()->subHours(4), 'published_at' => now()->subHours(4),
            ]);
        }

        $scope = fn () => app(ContentAccess::class)->scopeAnswers(DB::table('answers as a'), null)->where('a.question_id', $qid)->count();
        $this->assertSame(2, $scope());

        // B3 hides answer #1 with both flags.
        DB::table('answers')->where('id', $ids[1])->update(['removed_at' => now(), 'hidden_at' => now()]);
        $this->assertSame(1, $scope());

        // A moderator clears only hidden_at.
        DB::table('answers')->where('id', $ids[1])->update(['hidden_at' => null]);
        $this->assertSame(1, $scope(), 'removed_at alone must keep the row invisible');

        // Clearing removed_at as well restores it.
        DB::table('answers')->where('id', $ids[1])->update(['removed_at' => null]);
        $this->assertSame(2, $scope());
    }
}
