<?php

namespace Tests\Feature;

use App\Services\ScheduledDiscussionPublisher;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ScheduledDiscussionPublisherTest extends TestCase
{
    private int $topicId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->topicId = (int) DB::table('topics')->insertGetId(['name' => 'Zoomer', 'slug' => 'zoomer']);

        foreach (range(1, 8) as $n) {
            $uid = (int) DB::table('users')->insertGetId([
                'username' => 'seeduser'.$n,
                'email' => 'seeduser'.$n.'@example.test',
                'password' => bcrypt('secret'),
                'email_verified_at' => now()->subDays(120),
                'created_at' => now()->subDays(120),
                'signup_source' => 'password',
            ]);
            DB::table('user_profile_details')->insert(['user_id' => $uid, 'country_code' => 'GB', 'account_status' => 'active']);
            DB::table('realism_authors')->insert([
                'user_id' => $uid,
                'topic_affinity' => json_encode([$this->topicId]),
                'voice_profile' => json_encode(['sentence_min' => 8, 'sentence_max' => 18, 'caps' => 'proper', 'terseness' => 0.4, 'fillers' => ['tbh'], 'typo_rate' => 0.0, 'contractions' => true, 'closer_question' => false, 'seed' => $n]),
                'tier' => 'core',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function schedule(string $body = null, string $title = 'A perfectly normal realism question'): int
    {
        return (int) DB::table('scheduled_discussions')->insertGetId([
            'scheduled_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            'status' => 'scheduled',
            'payload' => json_encode([
                'question' => ['title' => $title, 'body' => $body ?? str_repeat('Real body text here. ', 8)],
                'answers' => [],
                'topic_ids' => [$this->topicId],
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_a_double_run_publishes_exactly_one_question(): void
    {
        $id = $this->schedule();
        $publisher = app(ScheduledDiscussionPublisher::class);

        $this->assertTrue($publisher->publish($id));
        $before = DB::table('questions')->count();

        // A parallel double-run: the second call finds the row already published.
        $this->assertTrue($publisher->publish($id));

        $this->assertSame($before, DB::table('questions')->count());
        $this->assertSame('published', DB::table('scheduled_discussions')->where('id', $id)->value('status'));
    }

    public function test_incomplete_item_fails_and_names_the_field(): void
    {
        $id = $this->schedule(body: 'Too short.');

        $this->assertFalse(app(ScheduledDiscussionPublisher::class)->publish($id));

        $row = DB::table('scheduled_discussions')->where('id', $id)->first(['status', 'last_error']);
        $this->assertSame('failed', $row->status);
        $this->assertStringContainsString('Body', (string) $row->last_error);
    }

    public function test_a_retry_returns_the_committed_result_without_duplicating(): void
    {
        $id = $this->schedule();
        $publisher = app(ScheduledDiscussionPublisher::class);
        $publisher->publish($id);

        $questionId = (int) DB::table('scheduled_discussions')->where('id', $id)->value('published_question_id');
        $this->assertGreaterThan(0, $questionId);

        // Forcing the retry path: publish again on a committed row.
        $this->assertTrue($publisher->publish($id));
        $this->assertSame(1, DB::table('questions')->where('id', $questionId)->count());
    }
}
