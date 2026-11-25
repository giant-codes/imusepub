<?php

namespace App\Console\Commands;

use App\Services\Realism\RosterService;
use App\Support\Realism\Weighted;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Generates ONE day of fully-explicit payload_version 2 items and writes them to a JSON file.
 * The same file is inserted verbatim on both sides, so it is the PUBLISHER (not the generator)
 * that has to reproduce the thread — which is exactly what the canary is testing.
 *
 * Contract rules enforced here (see docs/CONTENT-SCHEDULER-PROMPT.md section J):
 *  - `answers` is ALWAYS present, `[]` for quiet items;
 *  - author fields are user_id resolved against realism_authors, joined before the record time;
 *  - explicit timestamps ascend in slot order and are never equal;
 *  - slug is pre-resolved so the payload slug can never collide at publish;
 *  - per-author British/American spelling is baked here (bodies are stored verbatim).
 */
class RealismCanaryCommand extends Command
{
    protected $signature = 'realism:canary {--date=} {--count=24} {--out=docs/evidence/canary-day.json} {--prod} {--force}';

    protected $description = 'Generate one canary day of explicit payload_version 2 items';

    /** Bodies are verbatim, so regional spelling has to be baked at generation time. */
    private const SPELLING = [
        'colour' => 'color', 'favourite' => 'favorite', 'organise' => 'organize',
        'centre' => 'center', 'cheque' => 'check', 'behaviour' => 'behavior',
        'licence' => 'license', 'analyse' => 'analyze',
    ];

    private array $usedSlugs = [];

    private array $usedTitles = [];

    public function handle(RosterService $roster): int
    {
        if (app()->environment() === 'production' && ! $this->option('prod') && ! $this->option('force')) {
            $this->error('Refusing to run on production without --prod (or --force).');

            return self::FAILURE;
        }

        $count = max(1, (int) $this->option('count'));
        $date = Carbon::parse(($this->option('date') ?: now()->toDateString()).' 00:00:00');

        // Window: 06:00 -> (now - 60 min), so every item is due and every child lands in the past.
        $start = $date->copy()->addHours(6);
        $end = now()->subMinutes(60);
        if ($end->lessThanOrEqualTo($start)) {
            $end = $start->copy()->addMinutes(30);
        }
        $gap = $count > 1 ? intdiv(max(1, $start->diffInSeconds($end)), $count - 1) : 0;

        $topics = DB::table('topics')->inRandomOrder()->limit(60)->get(['id', 'name'])->all();
        if ($topics === []) {
            $this->error('No topics.');

            return self::FAILURE;
        }

        $items = [];
        for ($i = 0; $i < $count; $i++) {
            $at = $start->copy()->addSeconds($i * $gap);
            $topic = $topics[$i % count($topics)];
            $items[] = $this->buildItem($roster, $at, (int) $topic->id, (string) ($topic->name ?? 'this'));
        }

        $out = base_path((string) $this->option('out'));
        @mkdir(dirname($out), 0775, true);
        file_put_contents($out, json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $shapes = array_count_values(array_map(fn ($it) => count($it['payload']['answers']) === 0
            ? 'quiet'
            : (count($it['payload']['answers']) === 1 ? 'single' : 'full'), $items));

        $this->info('Wrote '.count($items).' items to '.$out);
        foreach ($shapes as $shape => $n) {
            $this->line("  {$shape}: {$n}");
        }

        return self::SUCCESS;
    }

    private function buildItem(RosterService $roster, Carbon $at, int $topicId, string $topic): array
    {
        $shape = Weighted::pick([18 => 'quiet', 34 => 'single', 48 => 'full'], 'full');
        $answerCount = $shape === 'quiet' ? 0 : ($shape === 'single' ? 1 : Weighted::int(2, 6));

        $replyCounts = [];
        for ($i = 0; $i < $answerCount; $i++) {
            $replyCounts[$i] = $shape === 'full'
                ? Weighted::pick([55 => 0, 30 => 1, 10 => 2, 5 => 3])
                : Weighted::int(0, 2);
        }
        $slotCount = $answerCount + array_sum($replyCounts);

        $authors = $roster->pick(max(2, $slotCount + 1), [$topicId], $at);
        if ($authors === []) {
            throw new \RuntimeException('Roster is empty — run realism:roster first.');
        }

        $cursor = 0;
        $take = function () use (&$cursor, $authors): array {
            $a = $authors[$cursor % count($authors)];
            $cursor++;

            return $a;
        };

        $op = $take();
        $title = $this->uniqueTitle($topic);
        $slug = $this->slug($title);

        $qAt = $at->copy()->subMinutes(45);
        $stamp = $qAt->copy();

        $answers = [];
        for ($i = 0; $i < $answerCount; $i++) {
            $a = $take();
            $stamp = $this->next($stamp, $at, 5, 55);
            $answer = [
                'author_user_id' => (int) $a['user_id'],
                'body' => $this->spell($this->answerBody($topic), ((int) $a['user_id'] % 2) === 0),
                'created_at' => $stamp->format('Y-m-d H:i:s'),
                'likes' => $this->answerLikes(),
                'comments' => [],
            ];
            for ($r = 0; $r < $replyCounts[$i]; $r++) {
                $c = $take();
                $stamp = $this->next($stamp, $at, 2, 30);
                $answer['comments'][] = [
                    'author_user_id' => (int) $c['user_id'],
                    'body' => $this->spell($this->replyBody(), ((int) $c['user_id'] % 2) === 0),
                    'created_at' => $stamp->format('Y-m-d H:i:s'),
                    'likes' => Weighted::pick([80 => Weighted::int(0, 1), 20 => Weighted::int(2, 9)]),
                ];
            }
            $answers[] = $answer;
        }

        return [
            'scheduled_at' => $at->format('Y-m-d H:i:s'),
            'payload' => [
                'payload_version' => 2,
                'slug' => $slug,
                'topic_ids' => [$topicId],
                'question' => [
                    'title' => $title,
                    'body' => $this->spell($this->questionBody($topic), ((int) $op['user_id'] % 2) === 0),
                    'author_user_id' => (int) $op['user_id'],
                    'created_at' => $qAt->format('Y-m-d H:i:s'),
                    'likes' => $this->questionLikes(),
                ],
                'answers' => $answers,
            ],
        ];
    }

    /** Strictly ascending, unique, and never in the future. Second granularity throughout. */
    private function next(Carbon $from, Carbon $ceiling, int $minMin, int $maxMin): Carbon
    {
        // now() carries microseconds that change between calls, so a guard comparing whole
        // Carbon objects can pass while both values FORMAT to the same second. Truncate to the
        // second and compare timestamps, otherwise children saturate to equal values at the
        // clamp limit and the publisher's monotonic fix-up has to repair the payload.
        $from = $from->copy()->startOfSecond();

        // Children may run up to 90 minutes past the scheduled moment, but never past now.
        $limit = $ceiling->copy()->addMinutes(90)->startOfSecond();
        $nowLimit = now()->subMinute()->startOfSecond();
        if ($limit->greaterThan($nowLimit)) {
            $limit = $nowLimit->copy();
        }

        $t = $from->copy()->addMinutes(Weighted::int($minMin, $maxMin))->startOfSecond();
        if ($t->greaterThan($limit)) {
            $t = $limit->copy();
        }
        if ($t->getTimestamp() <= $from->getTimestamp()) {
            $t = $from->copy()->addSecond();
        }

        return $t;
    }

    private function questionLikes(): int
    {
        return Weighted::pick([60 => Weighted::int(0, 3), 30 => Weighted::int(4, 22), 10 => Weighted::int(26, 95)]);
    }

    private function answerLikes(): int
    {
        return Weighted::pick([70 => Weighted::int(0, 2), 25 => Weighted::int(3, 12), 5 => Weighted::int(14, 40)]);
    }

    private function uniqueTitle(string $topic): string
    {
        $t = ucfirst(trim($topic));
        $bank = [
            'What actually breaks first when '.$t.' gets load put on it',
            'How do you tell a good '.$t.' setup from a cheap one',
            'Is '.$t.' still worth it this year or has it moved on',
            'The part of '.$t.' nobody explains properly at the start',
            'What is an honest baseline for '.$t.' before spending anything',
        ];
        $title = $bank[Weighted::int(0, count($bank) - 1)];
        if (Weighted::chance(0.25)) {
            $title = Weighted::pick([
                1 => lcfirst($title),
                2 => rtrim($title, '?').', and why the usual advice makes it worse',
            ], $title);
        }

        if (isset($this->usedTitles[$title]) || DB::table('questions')->where('title', $title)->exists()) {
            $title .= ' — '.Weighted::pick([
                1 => 'field notes', 2 => 'what the docs miss', 3 => 'a real-world view', 4 => 'after a week of it',
            ]);
        }
        $this->usedTitles[$title] = true;

        return $title;
    }

    private function slug(string $title): string
    {
        // Normalise EXACTLY as ScheduledDiscussionPublisher does, then trim again after the
        // length cut: a truncation that lands on a hyphen would otherwise leave a trailing '-'
        // in the payload slug which the publisher strips, so the stored slug would not equal
        // the payload slug and every reconciliation lookup would miss.
        $base = mb_strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title));
        $base = trim(preg_replace('/-+/', '-', $base), '-');
        $base = rtrim(mb_substr($base, 0, 70), '-');

        $slug = $base;
        $n = 1;
        while (isset($this->usedSlugs[$slug]) || DB::table('questions')->where('slug', $slug)->exists()) {
            $n++;
            $slug = $base.'-'.$n;
            if ($n > 60) {
                break;
            }
        }
        $this->usedSlugs[$slug] = true;

        return $slug;
    }

    private function spell(string $text, bool $british): string
    {
        if ($british) {
            return $text;
        }

        return str_replace(array_keys(self::SPELLING), array_values(self::SPELLING), $text);
    }

    private function questionBody(string $topic): string
    {
        $t = trim($topic);
        $open = [
            'Been running into this with '.$t.' and every write-up stops at the obvious part.',
            'Every guide on '.$t.' starts the same way and skips the bit that actually costs money.',
            'Trying to get a straight answer about '.$t.' without the usual hand-waving.',
            'Settling an argument about '.$t.' here rather than guessing again.',
        ];
        $mid = [
            'What I care about is the failure behaviour, not the happy path.',
            'The detail that matters is what it does under real load rather than in a demo.',
            'Most of the advice assumes everything is clean, and it never is.',
            'Happy to be corrected if the usual answer is right and it is only me.',
        ];
        $close = ['Anyone dealt with this properly?', 'How do you handle it?', 'What baseline would you accept?'];

        return $open[Weighted::int(0, 3)].' '.$mid[Weighted::int(0, 3)].' '.$close[Weighted::int(0, 2)];
    }

    private function answerBody(string $topic): string
    {
        $t = trim($topic);
        $open = [
            'In practice the failure is nearly always the same thing, and it is not the '.$t.'.',
            'Most of the '.$t.' advice gets the ordering wrong, which is why people give up.',
            'The honest answer is that it depends on how you measure it, and nobody does.',
            'Roughly the opposite of the accepted wisdom on '.$t.', in my experience.',
            'Worth separating the setup from the behaviour here, because they fail differently.',
            'Two things matter and the rest is noise: the failure mode and how you recover.',
        ];
        $close = [
            'Cheaper to test than to argue about.',
            'The favourite approach is usually the one that scales worst.',
            'Worth organising around the recovery path rather than the happy one.',
            'If the licence terms matter, check them before the behaviour does.',
            'That is the pattern I would analyse before committing anything.',
        ];

        return $open[Weighted::int(0, count($open) - 1)].' '.$close[Weighted::int(0, count($close) - 1)];
    }

    private function replyBody(): string
    {
        return Weighted::pick([
            1 => 'That matches what I see.',
            2 => 'Not sure that holds under load.',
            3 => 'Roughly right, with one caveat.',
            4 => 'This is the answer.',
            5 => 'Depends how you measure it.',
            6 => 'Opposite experience here.',
            7 => 'The colour of the outcome changes if you are at scale.',
            8 => 'Agreed, and the behaviour is the same for me.',
        ], 'Fair point.');
    }
}
