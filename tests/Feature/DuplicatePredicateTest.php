<?php

namespace Tests\Feature;

use App\Support\Realism\DuplicateBodies;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The regression fixture for D1: realism:verify and realism:archive:dedupe must agree on what a
 * duplicate body is. They previously diverged three ways (stored body_hash vs computed key,
 * LENGTH vs CHAR_LENGTH, and a cursor that hid everything below it), which let dedupe report
 * "0 groups" while verify counted 1,150.
 */
class DuplicatePredicateTest extends TestCase
{
    private function seedThreeIdenticalAnswers(): void
    {
        $body = str_repeat('Identical answer body long enough to clear the length floor. ', 2);

        $userId = (int) DB::table('users')->insertGetId([
            'username' => 'dupfx', 'email' => 'dupfx@example.test', 'password' => bcrypt('x'),
            'email_verified_at' => '2026-01-01 00:00:00', 'created_at' => '2026-01-01 00:00:00',
        ]);

        // questions.imported_author_id is FK-constrained, and --archive selects on it.
        DB::table('imported_discussion_authors')->insertOrIgnore([
            'id' => 1, 'source_scope_hash' => str_repeat('a', 64),
            'source_author_key' => str_repeat('b', 64), 'display_name' => 'dupfx imported',
        ]);

        $qid = (int) DB::table('questions')->insertGetId([
            'user_id' => $userId, 'imported_author_id' => 1, 'title' => 'Duplicate predicate fixture question here',
            'slug' => 'duplicate-predicate-fixture', 'body' => $body, 'audience' => 'public',
            'created_at' => '2026-02-01 09:00:00', 'updated_at' => '2026-02-01 09:00:00', 'published_at' => '2026-02-01 09:00:00',
        ]);

        foreach ([0, 1, 2] as $i) {
            DB::table('answers')->insert([
                'question_id' => $qid, 'user_id' => $userId, 'body' => $body,
                'created_at' => '2026-02-01 0'.($i + 1).':00:00', 'published_at' => '2026-02-01 0'.($i + 1).':00:00',
                'hidden_at' => null, 'removed_at' => null,
            ]);
        }
    }

    public function test_both_commands_report_the_same_duplicate_count(): void
    {
        $this->seedThreeIdenticalAnswers();

        // The shared predicate itself: 1 group of 3, so 2 rows must change.
        $this->assertSame(1, DuplicateBodies::countGroups('answers', true));
        $this->assertSame(2, DuplicateBodies::rowsToChange('answers', true));

        // dedupe
        Artisan::call('realism:archive:dedupe', ['--tables' => 'answers']);
        $dedupe = Artisan::output();
        $this->assertMatchesRegularExpression('/answers duplicate groups=(\d+)/', $dedupe);
        preg_match('/answers duplicate groups=(\d+)/', $dedupe, $m);
        $this->assertSame(1, (int) $m[1], 'dedupe must see the group the predicate sees');

        // verify
        Artisan::call('realism:verify', ['--archive' => true]);
        $verify = Artisan::output();
        $this->assertMatchesRegularExpression('/(\d+) duplicated answer body string\(s\)/', $verify);
        preg_match('/(\d+) duplicated answer body string\(s\)/', $verify, $v);
        $this->assertSame(1, (int) $v[1], 'verify must count the same group');

        $this->assertSame((int) $m[1], (int) $v[1], 'the two commands must agree');
    }

    public function test_predicate_ignores_short_and_hidden_rows(): void
    {
        $this->seedThreeIdenticalAnswers();

        // Below the length floor: three rows sharing a short body are not a duplicate group.
        DB::table('answers')->insert([
            'question_id' => DB::table('questions')->where('slug', 'duplicate-predicate-fixture')->value('id'),
            'user_id' => DB::table('users')->where('username', 'dupfx')->value('id'),
            'body' => 'short one', 'created_at' => '2026-02-01 10:00:00', 'published_at' => '2026-02-01 10:00:00',
            'hidden_at' => null, 'removed_at' => null,
        ]);

        $body = str_repeat('Identical answer body long enough to clear the length floor. ', 2);

        // Hidden: counted only in the all scope.
        DB::table('answers')->insert([
            'question_id' => DB::table('questions')->where('slug', 'duplicate-predicate-fixture')->value('id'),
            'user_id' => DB::table('users')->where('username', 'dupfx')->value('id'),
            'body' => $body, 'created_at' => '2026-02-01 11:00:00', 'published_at' => '2026-02-01 11:00:00',
            'hidden_at' => '2026-02-02 00:00:00', 'removed_at' => '2026-02-02 00:00:00',
        ]);

        // Same body as the visible three, so it is one group either way — but the hidden row is
        // excluded from the visible scope and included in the all scope, which is the point.
        $this->assertSame(1, DuplicateBodies::countGroups('answers', true), 'visible scope');
        $this->assertSame(2, DuplicateBodies::rowsToChange('answers', true), 'visible rows to change');
        $this->assertSame(1, DuplicateBodies::countGroups('answers', false), 'all scope');
        $this->assertSame(3, DuplicateBodies::rowsToChange('answers', false), 'all scope sees the hidden twin');
    }
}
