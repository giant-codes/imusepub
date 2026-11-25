<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * V1 fixture: contract rules fail a --batch, corpus rules are reported as shape= and never fail
 * one. A 100-item day drawn from a single cluster can satisfy the contract but not a corpus
 * expectation, so the split is what stops the daily hook crying wolf.
 */
class VerifyRuleClassesTest extends TestCase
{
    private function seedItem(int $answers, bool $breakContract = false): int
    {
        $uid = (int) DB::table('users')->insertGetId([
            'username' => 'vfx', 'email' => 'vfx@example.test', 'password' => bcrypt('x'),
            'email_verified_at' => '2026-01-01 00:00:00', 'created_at' => '2026-01-01 00:00:00',
        ]);

        $published = '2026-03-01 09:00:00';
        $qid = (int) DB::table('questions')->insertGetId([
            'user_id' => $uid, 'title' => 'Rule class fixture question long enough', 'slug' => 'rule-class-fixture-'.$answers,
            'body' => str_repeat('Rule class fixture body text. ', 6), 'audience' => 'public',
            'created_at' => $breakContract ? '2026-03-01 08:00:00' : $published,
            'updated_at' => $published, 'published_at' => $published,
        ]);

        for ($i = 0; $i < $answers; $i++) {
            DB::table('answers')->insert([
                'question_id' => $qid, 'user_id' => $uid, 'body' => 'Answer body '.$i.' long enough to be fine.',
                'created_at' => '2026-03-01 0'.($i + 1).':00:00', 'published_at' => '2026-03-01 0'.($i + 1).':00:00',
                'hidden_at' => null, 'removed_at' => null,
            ]);
        }

        return $qid;
    }

    public function test_unshaped_batch_passes_with_shape_noted(): void
    {
        // 6 answers, no single-answer items → fails the corpus rule (needs 3/20) but not the batch.
        $qid = $this->seedItem(6);

        Artisan::call('realism:verify', ['--batch' => (string) $qid]);
        $out = Artisan::output();

        $this->assertStringContainsString('shape=informational', $out);
        $this->assertStringContainsString('single-answer 0/1', $out);
        $this->assertStringNotContainsString('single-answer items (need', $out, 'corpus rule must not fail a batch');
    }

    public function test_contract_breach_still_fails_a_batch(): void
    {
        $qid = $this->seedItem(6, breakContract: true);

        Artisan::call('realism:verify', ['--batch' => (string) $qid]);
        $out = Artisan::output();

        $this->assertStringContainsString('published_at != created_at', $out);
        $this->assertStringContainsString('shape=informational', $out);
    }
}
