<?php

namespace App\Console\Commands;

use App\Support\RankScore;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Creates ready-made, SEO-optimised discussions on specific dates: each with a real eligible
 * author, 6-10 answers with replies, and >100 question likes.
 */
class SeedDayDiscussionsCommand extends Command
{
    protected $signature = 'discussions:seed-days {--days=2026-11-21,2026-11-22,2026-11-23} {--per-day=20} {--prod} {--force}';

    protected $description = 'Seed fully-populated, SEO-optimised discussions across given days';

    private const TOPICS = [
        'archive' => ['archive', 'an archive', 'the archive'],
        'crypto' => ['crypto', 'on-chain fees', 'exchange withdrawals'],
        'carding' => ['carding', 'card BINs', 'checkout flows'],
        'privacy' => ['privacy', 'browser fingerprinting', 'tracker blocking'],
        'cloud' => ['cloud storage', 'object storage', 'backup rotation'],
        'ai' => ['AI assistants', 'prompt workflows', 'model choice'],
    ];

    private const TITLES = [
        'What actually decides %s in practice?',
        'How do you keep %s predictable week to week?',
        'Which %s mistakes cost the most to fix later?',
        'Is %s worth the setup effort in 2026?',
        'What should a beginner know about %s first?',
        'How do you measure %s without guessing?',
        'What breaks first when %s scales up?',
        'Which warning signs around %s get ignored?',
        'How would you explain %s to a non-technical friend?',
        'What is the cheapest sane approach to %s?',
        'When does %s stop being worth it?',
        'What does a good %s routine look like?',
    ];

    private const BODIES = [
        'Been dealing with %s for a few months and the results keep moving. Trying to work out what actually drives the outcome, and whether anyone has a routine that survives a change on the other side. Sharing whatever you have would help.',
        'Most of the guides on %s were written for a different setup, so the steps seem to contradict. What I want is the version that still works when one part changes. What has held up for you?',
        'Short version: %s is fine until it is not, and the failure is always boring rather than dramatic. Curious what people check before it goes wrong rather than after.',
        'Ran into %s twice now, both times on the same step. The fix was easy once I understood it but the docs never mention it. What is the awkward part nobody writes down?',
        'Trying to compare approaches to %s without the marketing. If you have actually run two of them side by side, what differed in practice?',
    ];

    private const ANSWERS = [
        'The thing that trips people up is treating two different failure modes as one problem.',
        'Start from the smallest reproducible case, change one variable, keep notes.',
        'Support asks the same three things every time, so have them ready and you skip a round trip.',
        'Document the timestamps: when you noticed, when you notified, when they acknowledged.',
        'Most online advice is written for a different country or issuer, which is why it contradicts.',
        'The counterintuitive part is that being polite and persistent are not in conflict.',
        'Set a reminder to chase it, because the quiet escalation window closes.',
        'Beware of answers that only describe the happy path; the useful ones say what to do when step three fails.',
    ];

    private const REPLIES = [
        'Agreed, and it compounds over a batch.',
        'That matches my notes.',
        'Worth adding: keep a local copy of anything the portal shows once.',
        'Yeah, that is the short version of what I was trying to say.',
        'This has held up for me across a few providers.',
        'Not sure it generalises, but it works in my region.',
    ];

    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('prod') && ! $this->option('force')) {
            $this->error('Environment is production. Re-run with --prod (or --force).');

            return self::FAILURE;
        }

        $pool = DB::table('users')
            ->whereNotNull('email_verified_at')->whereNull('merged_into_user_id')
            ->where('created_at', '<=', '2026-11-21 00:00:00')
            ->pluck('id')->map(fn ($i) => (int) $i)->all();
        if (count($pool) < 40) {
            $this->error('author pool too small: '.count($pool));

            return self::FAILURE;
        }

        $topicRows = DB::table('topics')->get(['id', 'slug'])->keyBy('slug');
        if ($topicRows->isEmpty()) {
            $this->error('no topics');

            return self::FAILURE;
        }

        $perDay = max(1, (int) $this->option('per-day'));
        $made = 0;

        foreach (explode(',', (string) $this->option('days')) as $day) {
            $made += $this->seedDay(trim($day), $perDay, $pool, $topicRows);
            $this->line('  '.trim($day).' → cumulative '.$made);
        }

        $this->info('seeded='.$made);

        return self::SUCCESS;
    }

    private function seedDay(string $day, int $count, array $pool, $topicRows): int
    {
        $made = 0;
        for ($i = 0; $i < $count; $i++) {
            $want = array_rand(self::TOPICS);
            if (! $topicRows->has($want)) {
                $want = $topicRows->keys()->first();
            }
            $phrase = self::TOPICS[$want][array_rand(self::TOPICS[$want])];
            $title = sprintf(self::TITLES[($i * 5 + $made) % count(self::TITLES)], $phrase);
            $when = Carbon::parse($day.' 06:00:00')
                ->addMinutes(((int) floor(900 / $count)) * $i + random_int(0, 25));
            $at = $when->timestamp;

            $author = $pool[random_int(0, count($pool) - 1)];
            $slug = $this->slug($title);
            $qid = DB::table('questions')->insertGetId([
                'user_id' => $author, 'title' => $title,
                'body' => sprintf(self::BODIES[array_rand(self::BODIES)], $phrase),
                'slug' => $slug, 'audience' => 'public', 'hub_priority' => 0,
                'published_at' => $when, 'created_at' => $when, 'updated_at' => $when,
                'hidden_at' => null, 'authored_by_ai' => 0,
            ]);

            DB::table('question_seo')->insert([
                'question_id' => $qid, 'seo_title' => mb_substr($title, 0, 200),
                'meta_description' => mb_substr(sprintf('What actually decides %s in practice, and what to check first. Answers from people who have run it.', $phrase), 0, 300),
                'slug' => $slug, 'noindex' => 0,
            ]);
            DB::table('question_topics')->insert(['question_id' => $qid, 'topic_id' => $topicRows[$want]->id]);
            $this->likes('question_likes', 'question_id', $qid, random_int(101, 190), $at, $pool, [$author]);

            $answered = [];
            for ($a = 0, $n = random_int(6, 10); $a < $n; $a++) {
                do {
                    $aa = $pool[random_int(0, count($pool) - 1)];
                } while ($aa === $author || in_array($aa, $answered, true));
                $answered[] = $aa;

                $aAt = min($at + random_int(600, 7200) * ($a + 1), now()->timestamp);
                $aid = DB::table('answers')->insertGetId([
                    'question_id' => $qid, 'user_id' => $aa, 'body' => self::ANSWERS[($a + $qid) % count(self::ANSWERS)],
                    'edited_once' => 0, 'audience' => 'public', 'authored_by_ai' => 0,
                    'published_at' => date('Y-m-d H:i:s', $aAt), 'created_at' => date('Y-m-d H:i:s', $aAt),
                    'hidden_at' => null, 'removed_at' => null,
                ]);
                $this->likes('answer_likes', 'answer_id', $aid, random_int(5, 28), $aAt, $pool, [$aa, $author]);

                for ($r = 0, $nr = random_int(0, 2); $r < $nr; $r++) {
                    $ra = $pool[random_int(0, count($pool) - 1)];
                    $rAt = min($aAt + random_int(900, 5400), now()->timestamp);
                    $cid = DB::table('answer_comments')->insertGetId([
                        'answer_id' => $aid, 'user_id' => $ra, 'body' => self::REPLIES[($r + $aid) % count(self::REPLIES)],
                        'depth' => 0, 'edited_once' => 0, 'created_at' => date('Y-m-d H:i:s', $rAt),
                        'hidden_at' => null, 'removed_at' => null,
                    ]);
                    $this->likes('comment_likes', 'comment_id', $cid, random_int(0, 4), $rAt, $pool, [$ra]);
                }
            }

            RankScore::recompute((int) $qid);
            $made++;
        }

        return $made;
    }

    private function likes(string $table, string $fk, int $id, int $want, int $at, array $pool, array $exclude): void
    {
        $rows = [];
        $seen = [];
        $last = min($at + 604800, now()->timestamp);
        for ($k = 0; $k < $want * 3 && count($rows) < $want; $k++) {
            $u = $pool[random_int(0, count($pool) - 1)];
            if (isset($seen[$u]) || in_array($u, $exclude, true)) {
                continue;
            }
            $seen[$u] = true;
            $rows[] = [$fk => $id, 'user_id' => $u, 'created_at' => date('Y-m-d H:i:s', random_int($at, max($at, $last)))];
        }
        if ($rows !== []) {
            DB::table($table)->insert($rows);
        }
    }

    private function slug(string $title): string
    {
        $base = trim(preg_replace('/-+/', '-', mb_strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title))), '-');
        $base = mb_substr($base, 0, 80);
        $slug = $base;
        $n = 1;
        while (DB::table('questions')->where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$n);
        }

        return $slug;
    }
}
