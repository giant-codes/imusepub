<?php

namespace Tests\Feature;

use App\Services\SitemapBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * replyCount() answers "how many reply pages are eligible", and it is the expensive half of a
 * sitemap run: the builder COUNT loses the STRAIGHT_JOIN hint, so the planner drives from
 * `questions` and materialises everything. The raw rewrite has to keep the hint *and* return
 * exactly the same number as the builder over the same filter set.
 */
final class SitemapReplyCountTest extends TestCase
{
    private int $userId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');
        DB::beginTransaction();

        $this->userId = (int) DB::table('users')->insertGetId([
            'username' => 'replycount-fixture', 'email' => 'replycount@example.test',
            'password' => 'x', 'created_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel()) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    /** @param array<string, mixed> $question */
    private function question(string $slug, array $question = []): int
    {
        return (int) DB::table('questions')->insertGetId(array_merge([
            'title' => 'Reply count '.$slug, 'slug' => 'reply-count-'.$slug,
            'body' => str_repeat('Reply count fixture body long enough. ', 4),
            'user_id' => $this->userId, 'audience' => 'public',
            'published_at' => now(), 'created_at' => now(),
        ], $question));
    }

    private function answer(int $questionId, int $comments, bool $hidden = false): int
    {
        $id = (int) DB::table('answers')->insertGetId([
            'question_id' => $questionId, 'user_id' => $this->userId,
            'body' => 'Reply count answer body.', 'audience' => 'public',
            'published_at' => now(), 'created_at' => now(),
            'hidden_at' => $hidden ? now() : null,
        ]);

        for ($i = 0; $i < $comments; $i++) {
            DB::table('answer_comments')->insert([
                'answer_id' => $id, 'user_id' => $this->userId,
                'body' => 'Reply '.$i, 'created_at' => now(),
            ]);
        }

        return $id;
    }

    public function test_the_count_matches_the_filter_set_and_uses_the_hint(): void
    {
        $this->answer($this->question('eligible'), 3);
        $this->answer($this->question('thin'), 2);
        $this->answer($this->question('hidden-answer'), 3, true);
        $this->answer($this->question('hidden-question', ['hidden_at' => now()]), 3);
        $this->answer($this->question('private-question', ['audience' => 'members']), 3);

        $noindexed = $this->question('noindex');
        DB::table('question_seo')->insert(['question_id' => $noindexed, 'noindex' => 1]);
        $this->answer($noindexed, 3);

        $statements = [];
        DB::listen(static function ($query) use (&$statements): void {
            $statements[] = $query->sql;
        });

        $builder = app(SitemapBuilder::class);
        $count = $builder->freshReplyCount();
        $builder->freshReplyCount();
        $reference = $builder->replyCountViaBuilder();

        $this->assertSame(1, $count, 'only the eligible page counts');
        $this->assertSame($reference, $count, 'the raw count must equal the builder count');
        $this->assertNotEmpty(
            array_filter($statements, static fn (string $sql): bool => str_contains($sql, 'STRAIGHT_JOIN')),
            'the count must keep the STRAIGHT_JOIN hint',
        );
    }
}
