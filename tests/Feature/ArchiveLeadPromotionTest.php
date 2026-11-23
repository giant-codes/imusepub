<?php

namespace Tests\Feature;

use App\Services\ContentAccess;
use App\Support\LikeCount;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Hiding the current lead answer must promote the next-best survivor, and the QAPage
 * acceptedAnswer (which follows the lead) must move with it.
 */
final class ArchiveLeadPromotionTest extends TestCase
{
    private function leadId(int $questionId, ?int $viewerId = null): int
    {
        return (int) app(ContentAccess::class)
            ->scopeAnswers(DB::table('answers as a'), $viewerId)
            ->where('a.question_id', $questionId)
            ->orderByRaw(LikeCount::answerExpr('a').' DESC')
            ->orderBy('a.id')
            ->value('a.id');
    }

    public function test_hiding_the_lead_promotes_the_next_best_survivor(): void
    {
        $author = (int) DB::table('users')->insertGetId([
            'username' => 'leadauthor', 'email' => 'lead@example.test', 'password' => bcrypt('x'),
            'email_verified_at' => now()->subDays(200), 'created_at' => now()->subDays(200), 'signup_source' => 'password',
        ]);
        $qid = (int) DB::table('questions')->insertGetId([
            'user_id' => $author, 'title' => 'Lead promotion question here', 'slug' => 'lead-promotion-question-here',
            'body' => str_repeat('Body. ', 25), 'audience' => 'public',
            'created_at' => now()->subHours(5), 'updated_at' => now()->subHours(5), 'published_at' => now()->subHours(5),
        ]);

        $ids = [];
        foreach ([1, 2, 3] as $n) {
            $ids[$n] = (int) DB::table('answers')->insertGetId([
                'question_id' => $qid, 'user_id' => $author, 'body' => 'Answer '.$n.' '.str_repeat('x', 60 + $n),
                'audience' => 'public', 'created_at' => now()->subHours(4), 'published_at' => now()->subHours(4),
            ]);
        }
        // Give answer #1 the most likes, then #2, then #3.
        $likers = [];
        foreach (range(1, 5) as $k) {
            $likers[$k] = (int) DB::table('users')->insertGetId([
                'username' => 'liker'.$k.'x'.$author, 'email' => 'liker'.$k.'x'.$author.'@example.test',
                'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'signup_source' => 'password',
            ]);
        }
        foreach ([1, 2] as $n) {
            foreach (range(1, 5 - $n) as $k) {
                DB::table('answer_likes')->insert(['answer_id' => $ids[$n], 'user_id' => $likers[$k], 'created_at' => now()]);
            }
        }

        $this->assertSame($ids[1], $this->leadId($qid), 'lead is the highest-scored answer');

        // Hide the lead the way B3 does: both flags.
        DB::table('answers')->where('id', $ids[1])->update(['removed_at' => now(), 'hidden_at' => now()]);

        $promoted = $this->leadId($qid);
        $this->assertSame($ids[2], $promoted, 'lead promotes to the next-best survivor');
        $this->assertNotSame($ids[1], $promoted);
    }

    public function test_hidden_answers_leave_the_scope_but_stay_on_disk(): void
    {
        $author = (int) DB::table('users')->insertGetId([
            'username' => 'hideauthor', 'email' => 'hide2@example.test', 'password' => bcrypt('x'),
            'email_verified_at' => now()->subDays(200), 'created_at' => now()->subDays(200), 'signup_source' => 'password',
        ]);
        $qid = (int) DB::table('questions')->insertGetId([
            'user_id' => $author, 'title' => 'Hidden answers stay on disk', 'slug' => 'hidden-answers-stay-on-disk',
            'body' => str_repeat('Body. ', 25), 'audience' => 'public',
            'created_at' => now()->subHours(5), 'updated_at' => now()->subHours(5), 'published_at' => now()->subHours(5),
        ]);
        $aid = (int) DB::table('answers')->insertGetId([
            'question_id' => $qid, 'user_id' => $author, 'body' => str_repeat('y', 90),
            'audience' => 'public', 'created_at' => now()->subHours(4), 'published_at' => now()->subHours(4),
        ]);

        $scope = fn () => app(ContentAccess::class)->scopeAnswers(DB::table('answers as a'), null)->where('a.question_id', $qid)->count();
        $this->assertSame(1, $scope());

        DB::table('answers')->where('id', $aid)->update(['removed_at' => now(), 'hidden_at' => now()]);
        $this->assertSame(0, $scope(), 'a hidden answer leaves the visible scope');
        $this->assertSame(1, DB::table('answers')->where('id', $aid)->count(), 'the row is never hard-deleted');
    }
}
