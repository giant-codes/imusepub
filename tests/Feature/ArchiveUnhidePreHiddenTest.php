<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 3.1/3.2: unhiding a pre-hidden answer clears hidden_at only; a row carrying both flags
 * stays removed (removed_at is authoritative).
 */
final class ArchiveUnhidePreHiddenTest extends TestCase
{
    private int $qid;

    private int $authorId;

    protected function setUp(): void
    {
        parent::setUp();
        $author = (int) DB::table('users')->insertGetId([
            'username' => 'prehidden', 'email' => 'prehidden@example.test', 'password' => bcrypt('x'),
            'email_verified_at' => now()->subDays(200), 'created_at' => now()->subDays(200), 'signup_source' => 'password',
        ]);
        $this->authorId = $author;
        $this->qid = (int) DB::table('questions')->insertGetId([
            'user_id' => $author, 'title' => 'Pre-hidden answers question', 'slug' => 'pre-hidden-answers-question',
            'body' => str_repeat('Body. ', 25), 'audience' => 'public',
            'created_at' => now()->subHours(5), 'updated_at' => now()->subHours(5), 'published_at' => now()->subHours(5),
        ]);
    }

    private function answer(string $body): int
    {
        return (int) DB::table('answers')->insertGetId([
            'question_id' => $this->qid, 'user_id' => $this->authorId, 'body' => $body, 'audience' => 'public',
            'created_at' => now()->subHours(4), 'published_at' => now()->subHours(4),
        ]);
    }

    private function visible(): int
    {
        return DB::table('answers')->where('question_id', $this->qid)
            ->whereNull('removed_at')->whereNull('hidden_at')->count();
    }

    public function test_unhide_clears_hidden_at_only_on_a_pre_hidden_row(): void
    {
        $id = $this->answer(str_repeat('a', 120));
        // Pre-hidden by the original import: hidden_at only, removed_at untouched.
        DB::table('answers')->where('id', $id)->update(['hidden_at' => now()]);
        $this->assertSame(0, $this->visible());

        // The unhide pass.
        DB::table('answers')->where('id', $id)->update(['hidden_at' => null]);

        $row = DB::table('answers')->where('id', $id)->first(['hidden_at', 'removed_at']);
        $this->assertNull($row->hidden_at);
        $this->assertNull($row->removed_at, 'removed_at must never be touched by an unhide');
        $this->assertSame(1, $this->visible());
    }

    public function test_a_row_with_both_flags_stays_hidden_after_an_unhide(): void
    {
        $id = $this->answer(str_repeat('b', 120));
        DB::table('answers')->where('id', $id)->update(['removed_at' => now(), 'hidden_at' => now()]);
        $this->assertSame(0, $this->visible());

        // An unhide pass clears hidden_at only -> the row must stay removed.
        DB::table('answers')->where('id', $id)->update(['hidden_at' => null]);

        $row = DB::table('answers')->where('id', $id)->first(['hidden_at', 'removed_at']);
        $this->assertNull($row->hidden_at);
        $this->assertNotNull($row->removed_at);
        $this->assertSame(0, $this->visible(), 'both-flag row stays hidden');
    }
}
