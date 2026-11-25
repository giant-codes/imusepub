<?php

namespace Tests\Feature;

use App\Exceptions\PublishValidationException;
use App\Services\ScheduledDiscussionPublisher;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * P7 — the two determinism fixtures.
 *
 * A: a payload_version 2 payload reproduces slug, authors, bodies, like counts AND every
 *    explicit timestamp — per answer AND per reply. The timestamps are the point: they were
 *    silently dead until `$payloadAnswers` was moved above the v2 block (read at 289, assigned
 *    at 304), so they must be asserted per record or a refactor re-opens it.
 * B: a v1 payload with NO answers key keeps the old roster/engine behaviour (regression guard
 *    for the fallback that bug 3's "presence is authoritative" change could otherwise mask).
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

    /** A real, eligible user with NO realism_authors row — so it carries no voice profile. */
    private function userWithoutRosterRow(string $name): int
    {
        return (int) DB::table('users')->insertGetId([
            'username' => $name, 'email' => $name.'@example.test', 'password' => bcrypt('x'),
            'email_verified_at' => '2026-01-01 00:00:00', 'created_at' => '2026-01-01 00:00:00',
        ]);
    }

    /** Enough distinct authors that a randomly drawn thread shape can always be staffed. */
    private function roster(int $n = 40): void
    {
        for ($i = 0; $i < $n; $i++) {
            $this->user('bulk'.$i);
        }
    }

    /**
     * Full-explicit v2 payload: 2 answers, each with exactly 1 reply, every value named.
     * Slot order is answer0, reply0, answer1, reply1 — the timestamps ascend in that order,
     * so no monotonic fix-up can rewrite them.
     */
    private function explicitPayload(): array
    {
        $this->roster();

        return [
            'payload_version' => 2,
            'slug' => 'det-fixture-v2-explicit',
            'topic_ids' => [],
            'question' => [
                'title' => 'What actually separates a clean cc from a junk one here',
                'body' => str_repeat('Body text for the determinism fixture. ', 6),
                'author_user_id' => $this->user('detopa'),
                'created_at' => '2026-11-20 09:00:00',
                'likes' => 30,
            ],
            'answers' => [
                [
                    'body' => 'A blunt first answer that is long enough to pass validation easily.',
                    'author_user_id' => $this->user('detans1'),
                    'created_at' => '2026-11-20 09:30:00',
                    'likes' => 8,
                    'comments' => [[
                        'body' => 'Replying in disagreement, briefly.',
                        'author_user_id' => $this->user('detrep1'),
                        'created_at' => '2026-11-20 10:15:00',
                        'likes' => 3,
                    ]],
                ],
                [
                    'body' => 'A second answer so slot order cannot hide a dead timestamp.',
                    'author_user_id' => $this->user('detans2'),
                    'created_at' => '2026-11-20 11:00:00',
                    'likes' => 6,
                    'comments' => [[
                        'body' => 'A reply hanging off the second answer.',
                        'author_user_id' => $this->user('detrep2'),
                        'created_at' => '2026-11-20 11:45:00',
                        'likes' => 2,
                    ]],
                ],
            ],
        ];
    }

    private function schedule(array $payload): int
    {
        return (int) DB::table('scheduled_discussions')->insertGetId([
            'status' => 'scheduled', 'scheduled_at' => '2026-11-20 08:00:00',
            'payload' => json_encode($payload), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_v2_explicit_payload_is_reproduced_exactly(): void
    {
        $payload = $this->explicitPayload();
        $id = $this->schedule($payload);

        $this->assertTrue(app(ScheduledDiscussionPublisher::class)->publish($id));

        $q = DB::table('questions')->where('title', $payload['question']['title'])->first();
        $this->assertNotNull($q);
        $this->assertSame($payload['slug'], (string) $q->slug, 'slug is honoured verbatim');
        $this->assertSame($payload['question']['author_user_id'], (int) $q->user_id, 'question author');
        $this->assertSame($payload['question']['created_at'], (string) $q->created_at, 'question created_at from payload');
        $this->assertSame($payload['question']['created_at'], (string) $q->published_at, 'published_at == payload time');
        $this->assertSame(trim($payload['question']['body']), (string) $q->body, 'question body verbatim');
        $this->assertSame(
            $payload['question']['likes'],
            DB::table('question_likes')->where('question_id', $q->id)->count(),
            'question likes',
        );

        $answers = DB::table('answers')->where('question_id', $q->id)->orderBy('id')->get();
        $this->assertCount(2, $answers, 'exactly the payload answers — no band draw may add or drop one');

        foreach ($answers as $i => $a) {
            $want = $payload['answers'][$i];
            $this->assertSame($want['author_user_id'], (int) $a->user_id, "answer {$i} author");
            // P3: this must be the payload value, NOT a $times[] value derived from now().
            $this->assertSame($want['created_at'], (string) $a->created_at, "answer {$i} timestamp comes from the payload");
            $this->assertSame($want['body'], (string) $a->body, "answer {$i} body verbatim");
            $this->assertSame(
                $want['likes'],
                DB::table('answer_likes')->where('answer_id', $a->id)->count(),
                "answer {$i} likes",
            );

            $replies = DB::table('answer_comments')->where('answer_id', $a->id)->orderBy('id')->get();
            $this->assertCount(1, $replies, "answer {$i} reply count");
            $this->assertSame($want['comments'][0]['author_user_id'], (int) $replies[0]->user_id, "reply {$i} author");
            $this->assertSame($want['comments'][0]['created_at'], (string) $replies[0]->created_at, "reply {$i} timestamp comes from the payload");
            $this->assertSame($want['comments'][0]['body'], (string) $replies[0]->body, "reply {$i} body verbatim");
            $this->assertSame(
                $want['comments'][0]['likes'],
                DB::table('comment_likes')->where('comment_id', $replies[0]->id)->count(),
                "reply {$i} likes",
            );
        }

        // Strictly increasing and never equal — the property the old single-$now broke.
        $stamps = array_merge(
            [(string) $q->created_at],
            $answers->map(fn ($a) => (string) $a->created_at)->all(),
            DB::table('answer_comments')->whereIn('answer_id', $answers->pluck('id'))
                ->orderBy('id')->pluck('created_at')->map(fn ($t) => (string) $t)->all(),
        );
        $this->assertSame($stamps, array_values(array_unique($stamps)), 'no two records share a timestamp');
    }

    public function test_v1_payload_keeps_the_old_behaviour(): void
    {
        // NO payload_version and NO answers key: the roster and the engine decide everything.
        $payload = [
            'question' => [
                'title' => 'Is a v1 payload still handled the way it always was here',
                'body' => str_repeat('Legacy body text for the regression fixture. ', 6),
                'likes' => 999,
            ],
            'topic_ids' => [],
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

        // The shape comes from the band draw, so only the engine's own bound can be asserted.
        $this->assertLessThanOrEqual(
            11,
            DB::table('answers')->where('question_id', $q->id)->count(),
            'v1 shape comes from the engine, not the payload',
        );
    }

    public function test_v2_rejects_an_author_that_has_no_roster_row(): void
    {
        $payload = $this->explicitPayload();
        $payload['question']['author_user_id'] = $this->userWithoutRosterRow('noroaster');
        $id = $this->schedule($payload);

        // publish() swallows the exception into last_error rather than rethrowing, so the
        // assertion is on the recorded cause — and on nothing having been inserted.
        $this->assertFalse(app(ScheduledDiscussionPublisher::class)->publish($id));

        $row = DB::table('scheduled_discussions')->where('id', $id)->first();
        $this->assertSame('failed', $row->status);
        $this->assertStringContainsString('question.author_user_id', (string) $row->last_error);
        $this->assertStringContainsString('realism_authors row', (string) $row->last_error);
        $this->assertSame(0, DB::table('questions')->where('title', $payload['question']['title'])->count());
    }
}
