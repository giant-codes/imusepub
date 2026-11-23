<?php

namespace Tests\Feature;

use App\Services\Realism\RealismLint;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class RealismLintBatchTest extends TestCase
{
    public function test_a_two_item_batch_with_identical_answer_counts_passes(): void
    {
        $topicId = (int) DB::table('topics')->insertGetId(['name' => 'Zed', 'slug' => 'zed']);
        $authorA = $this->author('lintauthora');
        $authorB = $this->author('lintauthorb');
        $published = now()->subHour();

        $ids = [];
        foreach ([['Alpha question about things', $authorA], ['Bravo question about things', $authorB]] as [$title, $author]) {
            $qid = (int) DB::table('questions')->insertGetId([
                'user_id' => $author, 'title' => $title, 'slug' => strtolower(str_replace(' ', '-', $title)),
                'body' => str_repeat('Body. ', 25), 'audience' => 'public',
                'created_at' => $published, 'updated_at' => $published, 'published_at' => $published,
            ]);
            DB::table('question_topics')->insert(['question_id' => $qid, 'topic_id' => $topicId]);
            // Identical answer count on both items, and identical gaps.
            foreach (range(0, 1) as $n) {
                $when = $published->copy()->addMinutes($n * 5);
                DB::table('answers')->insert([
                    'question_id' => $qid, 'user_id' => $author,
                    'body' => 'Answer body '.$qid.'-'.$n.' '.str_repeat('x', 60),
                    'created_at' => $when, 'published_at' => $when, 'audience' => 'public',
                ]);
            }
            $ids[] = $qid;
        }

        $result = app(RealismLint::class)->lintBatch($ids);

        $this->assertTrue($result['ok'], 'Violations: '.implode(', ', $result['failed']));
        $this->assertTrue($result['checks']['answer_count_variance']['skipped']);
        $this->assertTrue($result['checks']['title_length_variance']['skipped']);
    }

    public function test_a_lone_item_clustered_against_the_corpus_fails(): void
    {
        $topicId = (int) DB::table('topics')->insertGetId(['name' => 'Corpus', 'slug' => 'corpus']);
        $author = $this->author('corpusauthor');

        // Synthetic corpus: 11 identical-shape items, each with exactly 3 same-length answers.
        for ($i = 0; $i < 11; $i++) {
            $qid = (int) DB::table('questions')->insertGetId([
                'user_id' => $author, 'title' => 'Corpus question number '.str_pad((string) $i, 2, '0'),
                'slug' => 'corpus-question-'.$i, 'body' => str_repeat('Corpus. ', 25), 'audience' => 'public',
                'created_at' => now()->subHours($i + 2), 'updated_at' => now()->subHours($i + 2), 'published_at' => now()->subHours($i + 2),
            ]);
            foreach (range(0, 2) as $n) {
                $when = now()->subHours($i + 2)->addMinutes($n * 5);
                DB::table('answers')->insert([
                    'question_id' => $qid, 'user_id' => $author, 'body' => 'Corpus answer '.$i.'-'.$n.' '.str_repeat('y', 60),
                    'created_at' => $when, 'published_at' => $when, 'audience' => 'public',
                ]);
            }
        }

        // The lone item also has 3 answers, so it clusters perfectly with the corpus.
        $lone = (int) DB::table('questions')->insertGetId([
            'user_id' => $author, 'title' => 'Lone clustered item', 'slug' => 'lone-clustered-item',
            'body' => str_repeat('Lone. ', 25), 'audience' => 'public',
            'created_at' => now()->subMinutes(30), 'updated_at' => now()->subMinutes(30), 'published_at' => now()->subMinutes(30),
        ]);
        foreach (range(0, 2) as $n) {
            $when = now()->subMinutes(30)->addMinutes($n * 5);
            DB::table('answers')->insert([
                'question_id' => $lone, 'user_id' => $author, 'body' => 'Lone answer '.$n.' '.str_repeat('z', 60),
                'created_at' => $when, 'published_at' => $when, 'audience' => 'public',
            ]);
        }

        $result = app(RealismLint::class)->lintBatch([$lone]);

        $this->assertFalse($result['checks']['answer_count_variance']['skipped']);
        $this->assertFalse($result['ok'], 'A perfectly-clustered lone item must fail');
        $this->assertContains('answer_count_variance', $result['failed']);
    }

    private function author(string $name): int
    {
        $uid = (int) DB::table('users')->insertGetId([
            'username' => $name, 'email' => $name.'@example.test', 'password' => bcrypt('secret'),
            'email_verified_at' => now()->subDays(200), 'created_at' => now()->subDays(200), 'signup_source' => 'password',
        ]);
        // One prior answer so they are not "first time".
        $priorQ = (int) DB::table('questions')->insertGetId([
            'user_id' => $uid, 'title' => 'Prior '.$name, 'slug' => 'prior-'.$name,
            'body' => str_repeat('Prior. ', 25), 'audience' => 'public',
            'created_at' => now()->subDays(30), 'updated_at' => now()->subDays(30), 'published_at' => now()->subDays(30),
        ]);
        DB::table('answers')->insert([
            'question_id' => $priorQ, 'user_id' => $uid, 'body' => str_repeat('Prior answer. ', 10),
            'created_at' => now()->subDays(30), 'published_at' => now()->subDays(30), 'audience' => 'public',
        ]);

        return $uid;
    }
}
