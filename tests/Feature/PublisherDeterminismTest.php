<?php

namespace Tests\Feature;

use App\Services\ScheduledDiscussionPublisher;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * P7 — the two determinism fixtures.
 *
 * A: a payload_version 2 payload reproduces authors, timestamps and like counts exactly.
 * B: a v1 payload keeps the old roster/engine behaviour (this is the regression guard).
 */
class PublisherDeterminismTest extends TestCase
{
    private function user(string $name, string $joined = '2026-01-01 00:00:00'): int
    {
        $id = (int) DB::table('users')->insertGetId([
            'username' => $name, 'email' => $name.'@example.test', 'password' => bcrypt('x'),
            'email_verified_at' => $joined, 'created_at' => $joined,
        ]);

        // The publisher picks from realism_authors, not users directly. Store this the way
        // ensureRoster() would — tier 'core' needs no affinity, so the fixture is a valid row.
        DB::table('realism_authors')->insert([
            'user_id' => $id, 'tier' => 'core', 'voice_profile' => json_encode([]),
            'topic_affinity' => json_encode([]), 'seeded_answer_count' => 0, 'active' => 1,
            'created_at' => $joined,
        ]);

        return $id;
    }

    /** Enough distinct authors that a randomly drawn thread shape can always be staffed. */
    private function roster(int $n = 40): void
    {
        for ($i = 0; $i < $n; $i++) {
            $this->user('bulk'.$i);
        }
    }

    private function payload(array $overrides = []): array
    {
        // The isolated test DB starts with no roster, and like counts are capped by how many
        // distinct likers exist — so give it one big enough for the counts asserted below.
        $this->roster();

        return array_merge([
            'payload_version' => 2,
            'question' => [
                'title' => 'What actually separates a clean cc from a junk one here',
                'body' => str_repeat('Body text for the determinism fixture. ', 6),
                'author_user_id' => $this->user('detopa'),
                'created_at' => '2026-11-20 09:00:00',
                'likes' => 30,
            ],
            'topic_ids' => [],
            'answers' => [[
                'body' => 'A blunt first answer that is long enough to pass validation easily.',
                'author_user_id' => $this->user('detans'),
                'created_at' => '2026-11-20 09:30:00',
                'likes' => 8,
                'comments' => [[
                    'body' => 'Replying in disagreement, briefly.',
                    'author_user_id' => $this->user('detrep'),
                    'created_at' => '2026-11-20 10:15:00',
                    'likes' => 3,
                ]],
            ]],
        ], $overrides);
    }

    private function schedule(array $payload): int
    {
        return (int) DB::table('scheduled_discussions')->insertGetId([
            'status' => 'scheduled', 'scheduled_at' => '2026-11-20 08:00:00',
            'payload' => json_encode($payload), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_v2_payload_is_reproduced_exactly(): void
    {
        $payload = $this->payload();
        $id = $this->schedule($payload);

        $this->assertTrue(app(ScheduledDiscussionPublisher::class)->publish($id));

        $q = DB::table('questions')->where('title', $payload['question']['title'])->first();
        $this->assertNotNull($q);
        $this->assertSame($payload['question']['author_user_id'], (int) $q->user_id, 'question author');
        $this->assertSame($payload['question']['created_at'], (string) $q->published_at, 'question time');
        $this->assertSame($payload['question']['created_at'], (string) $q->created_at, 'question created_at');
        $this->assertSame($payload['question']['likes'], DB::table('question_likes')->where('question_id', $q->id)->count(), 'question likes');

        $a = DB::table('answers')->where('question_id', $q->id)->first();
        $this->assertNotNull($a);
        $this->assertSame($payload['answers'][0]['author_user_id'], (int) $a->user_id, 'answer author');
        $this->assertSame($payload['answers'][0]['created_at'], (string) $a->created_at, 'answer time');
        $this->assertSame($payload['answers'][0]['likes'], DB::table('answer_likes')->where('answer_id', $a->id)->count(), 'answer likes');

        $c = DB::table('answer_comments')->where('answer_id', $a->id)->first();
        $this->assertNotNull($c);
        $this->assertSame($payload['answers'][0]['comments'][0]['body'], (string) $c->body, 'reply body');
        $this->assertSame($payload['answers'][0]['comments'][0]['author_user_id'], (int) $c->user_id, 'reply author');
        $this->assertSame($payload['answers'][0]['comments'][0]['created_at'], (string) $c->created_at, 'reply time');
        $this->assertSame($payload['answers'][0]['comments'][0]['likes'], DB::table('comment_likes')->where('comment_id', $c->id)->count(), 'reply likes');
    }

    public function test_v1_payload_keeps_the_old_behaviour(): void
    {
        // No payload_version, no explicit authors/times/likes: the roster and the engine decide.
        $payload = [
            'question' => [
                'title' => 'Is a v1 payload still handled the way it always was here',
                'body' => str_repeat('Legacy body text for the regression fixture. ', 6),
                'likes' => 999,
            ],
            'topic_ids' => [],
            'answers' => [['body' => 'Legacy answer body that is comfortably long enough.']],
        ];
        $this->roster();
        $this->user('v1op');
        $this->user('v1ans');

        $id = $this->schedule($payload);
        $this->assertTrue(app(ScheduledDiscussionPublisher::class)->publish($id));

        $q = DB::table('questions')->where('title', $payload['question']['title'])->first();
        $this->assertNotNull($q);
        $likes = DB::table('question_likes')->where('question_id', $q->id)->count();
        $this->assertGreaterThan(0, $likes);
        $this->assertNotSame(999, $likes, 'v1 must ignore question.likes');
        $this->assertNotNull(DB::table('answers')->where('question_id', $q->id)->first());
    }
}
