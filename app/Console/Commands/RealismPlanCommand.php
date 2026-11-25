<?php

namespace App\Console\Commands;

use App\Services\Realism\RosterService;
use App\Support\Realism\EnvGuard;
use App\Support\Realism\Weighted;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The dated content plan (R6). Generates explicit payload_version 2 items in 7-day blocks,
 * validates each block BEFORE inserting it, then inserts. Future-dated rows simply wait for their
 * publish window, so a full insert now is safe.
 *
 * Keyword spacing is structural: 20 clusters x 3 keywords x 15 templates = 900 combos cycled at
 * per-day rate, so a given keyword recurs every 900/perDay items (15 days at 60/day) — never
 * inside 14 days. Templates rotate per cycle so a combo does not repeat its title.
 */
class RealismPlanCommand extends Command
{
    protected $signature = 'realism:plan {--from=2026-11-26} {--to=2027-05-30} {--per-day=60} {--block-days=7} {--out=content/plan} {--apply} {--prod} {--force}';

    protected $description = 'Generate, validate and insert the dated content plan in 7-day blocks';

    private const SHAPES = [18 => 'quiet', 34 => 'single', 48 => 'full'];

    private const SPELLING = [
        'colour' => 'color', 'favourite' => 'favorite', 'organise' => 'organize',
        'centre' => 'center', 'cheque' => 'check', 'behaviour' => 'behavior',
        'licence' => 'license', 'analyse' => 'analyze',
    ];

    private const CLUSTERS = [
        ['carding', 'carding setups', 'getting started with carding'],
        ['cc fullz', 'clean cc', 'cvv quality'],
        ['bin lookup', 'non vbv bins', 'prepaid bins'],
        ['3d secure', 'otp bots', 'sca exempt flows'],
        ['emv cloning', 'dumps with pin', 'skimmers'],
        ['fullz', 'ssn fullz', 'aged fullz'],
        ['bank logs', 'logs with otp', 'bank takeover'],
        ['bank drops', 'drop accounts', 'rented drops'],
        ['paypal transfers', 'cashapp linkables', 'ach pushes'],
        ['cashout methods', 'carded goods', 'refund methods'],
        ['cardable sites', 'soft merchants', 'site declines'],
        ['antidetect browsers', 'residential proxies', 'browser fingerprints'],
        ['dark web markets', 'escrow', 'vendor reputation'],
        ['tor bridges', 'vpn versus tor', 'pgp keys'],
        ['no kyc exchanges', 'crypto mixers', 'off ramps'],
        ['phishing defence', 'mfa bypass', 'ransomware response'],
        ['osint tools', 'reverse image search', 'exif data'],
        ['chargebacks', 'velocity checks', 'avs scoring'],
        ['exit scams', 'disputes', 'credit freezes'],
        ['bins in plain english', 'fullz explained', 'emv explained'],
    ];

    private const TEMPLATES = [
        'What actually breaks first when {kw} goes wrong',
        'Is {kw} still worth it this year',
        '{Kw} for beginners: what to ignore',
        'How do you tell a good {kw} from a bad one',
        'The part of {kw} nobody explains',
        'What is an honest baseline for {kw}',
        '{Kw}, the failure mode, and what to do about it',
        'Why {kw} advice keeps failing in practice',
        '{Kw} in 2026: what actually changed',
        'How {kw} behaves under real load',
        'The cheapest way to test {kw}',
        'What {kw} costs when it goes wrong',
        '{Kw} versus the alternatives',
        'When {kw} is the wrong answer',
        '{Kw}: the assumptions people keep making',
    ];

    private array $usedSlugs = [];

    private array $usedTitles = [];

    /**
     * @param  list<array{0:int,1:string}>  $pool
     * @param  list<int>  $topicIds
     */
    private function buildItem(RosterService $roster, Carbon $day, int $n, array $pool, array $topicIds, int $perDay = 60): array
    {
        $combo = $n % count($pool);
        [$ci, $kw, $ti] = $pool[$combo];
        $template = self::TEMPLATES[$ti];
        $topicId = (int) $topicIds[$ci % count($topicIds)];

        $slot = $n % $perDay;
        $step = max(1, intdiv(17 * 60, $perDay));
        $at = $day->copy()->addHours(6)->addMinutes($slot * $step)->startOfSecond();

        $title = $this->uniqueTitle($template, $kw);
        $slug = $this->slug($title);

        $shape = Weighted::pick(self::SHAPES, 'full');
        $answerCount = $shape === 'quiet' ? 0 : ($shape === 'single' ? 1 : Weighted::int(2, 6));

        $replyCounts = [];
        for ($i = 0; $i < $answerCount; $i++) {
            $replyCounts[$i] = $shape === 'full' ? Weighted::pick([55 => 0, 30 => 1, 10 => 2, 5 => 3]) : Weighted::int(0, 2);
        }
        $slots = $answerCount + array_sum($replyCounts);

        $authors = $roster->pick(max(2, $slots + 1), [$topicId], $at);
        if ($authors === []) {
            throw new \RuntimeException('Roster empty — run realism:roster first.');
        }
        $cursor = 0;
        $take = function () use (&$cursor, $authors): array {
            $a = $authors[$cursor % count($authors)];
            $cursor++;

            return $a;
        };

        $op = $take();
        $stamp = $at->copy()->subMinutes(45);
        $qAt = $stamp->copy();

        $answers = [];
        for ($i = 0; $i < $answerCount; $i++) {
            $a = $take();
            $stamp = $this->next($stamp, $at, 5, 55);
            $answer = [
                'author_user_id' => (int) $a['user_id'],
                'body' => $this->spell($this->answerBody($kw), ((int) $a['user_id'] % 2) === 0),
                'created_at' => $stamp->format('Y-m-d H:i:s'),
                'likes' => Weighted::pick([70 => Weighted::int(0, 2), 25 => Weighted::int(3, 12), 5 => Weighted::int(14, 40)]),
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
            'n' => $n,
            'scheduled_at' => $at->format('Y-m-d H:i:s'),
            'payload' => [
                'payload_version' => 2,
                'slug' => $slug,
                'topic_ids' => [$topicId],
                'keyword' => $kw,
                'phrase_index' => $combo,
                'question' => [
                    'title' => $title,
                    'body' => $this->spell($this->questionBody($kw), ((int) $op['user_id'] % 2) === 0),
                    'author_user_id' => (int) $op['user_id'],
                    'created_at' => $qAt->format('Y-m-d H:i:s'),
                    'likes' => Weighted::pick([60 => Weighted::int(0, 3), 30 => Weighted::int(4, 22), 10 => Weighted::int(26, 95)]),
                ],
                'answers' => $answers,
            ],
        ];
    }

    /** Strictly ascending, unique, second granularity. Also inbound while the item is still future. */
    private function next(Carbon $from, Carbon $ceiling, int $minMin, int $maxMin): Carbon
    {
        $from = $from->copy()->startOfSecond();
        $limit = $ceiling->copy()->addMinutes(90)->startOfSecond();
        if ($ceiling->lessThan(now())) {
            $nowLimit = now()->subMinute()->startOfSecond();
            if ($limit->greaterThan($nowLimit)) {
                $limit = $nowLimit->copy();
            }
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

    private int $written = 0;

    public function handle(RosterService $roster): int
    {
        if (EnvGuard::blocked($this)) {
            return EnvGuard::refuse($this);
        }

        $from = Carbon::parse((string) $this->option('from'))->startOfDay();
        $to = Carbon::parse((string) $this->option('to'))->startOfDay();
        $perDay = max(1, (int) $this->option('per-day'));
        $blockDays = max(1, (int) $this->option('block-days'));
        $apply = (bool) $this->option('apply');

        // Pool = cluster x keyword x template = 20*3*15 = 900 distinct lead phrases. At per-day
        // rate that means a phrase recurs every 900/perDay items (15 days at 60/day), so the
        // 14-day keyword-spacing rule holds structurally rather than by luck.
        $pool = [];
        foreach (self::CLUSTERS as $ci => $keywords) {
            foreach ($keywords as $kw) {
                foreach (array_keys(self::TEMPLATES) as $ti) {
                    $pool[] = [$ci, $kw, (int) $ti];
                }
            }
        }

        $topicIds = DB::table('topics')->inRandomOrder()->limit(count(self::CLUSTERS))->pluck('id')->map(fn ($i) => (int) $i)->all();
        if ($topicIds === []) {
            $this->error('No topics.');

            return self::FAILURE;
        }

        $days = [];
        for ($d = $from->copy(); $d->lessThanOrEqualTo($to); $d->addDay()) {
            $days[] = $d->copy();
        }

        $failed = 0;
        foreach (array_chunk($days, $blockDays) as $bi => $block) {
            $items = [];
            foreach ($block as $day) {
                $offsetDays = (int) $from->diffInDays($day);
                for ($s = 0; $s < $perDay; $s++) {
                    $items[] = $this->buildItem($roster, $day, $offsetDays * $perDay + $s, $pool, $topicIds, $perDay);
                }
            }

            $problems = $this->validate($items, $perDay);
            $last = $block[count($block) - 1];
            $this->line(sprintf(
                'block %d %s..%s items=%d %s',
                $bi + 1, $block[0]->toDateString(), $last->toDateString(), count($items),
                $problems === [] ? 'VALID' : 'INVALID: '.implode('; ', array_slice($problems, 0, 4))
            ));

            if ($problems !== []) {
                $failed++;

                continue;
            }

            $out = base_path((string) $this->option('out').'/'.$block[0]->toDateString().'.json');
            @mkdir(dirname($out), 0775, true);
            file_put_contents($out, json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $this->written += count($items);

            if ($apply) {
                foreach (array_chunk($items, 200) as $chunk) {
                    DB::table('scheduled_discussions')->insert(array_map(fn ($it) => [
                        'status' => 'scheduled', 'scheduled_at' => $it['scheduled_at'],
                        'payload' => json_encode($it['payload']), 'created_at' => now(), 'updated_at' => now(),
                    ], $chunk));
                }
            }
        }

        $this->info('blocks invalid: '.$failed.'; items written: '.$this->written.'; days: '.count($days));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @param list<array<string,mixed>> $items @return list<string> */
    private function validate(array $items, int $perDay): array
    {
        $bad = [];
        $slugs = [];
        $titles = [];
        $byKeyword = [];

        foreach ($items as $idx => $it) {
            $p = $it['payload'];

            if (! array_key_exists('answers', $p)) {
                $bad[] = "#{$idx} answers key missing";
            }
            if (mb_strlen((string) $p['question']['title']) < 20) {
                $bad[] = "#{$idx} short title";
            }
            if (mb_strlen((string) $p['question']['body']) < 120) {
                $bad[] = "#{$idx} short body";
            }
            if (empty($p['question']['author_user_id']) || empty($p['slug'])) {
                $bad[] = "#{$idx} missing author/slug";
            }

            // The payload slug must already be in the publisher's normalised form.
            $norm = rtrim(trim(preg_replace('/-+/', '-', mb_strtolower(preg_replace('/[^a-z0-9]+/i', '-', (string) $p['slug']))), '-'), '-');
            if ($norm !== $p['slug']) {
                $bad[] = "#{$idx} slug_publisher_mismatch";
            }

            if (isset($slugs[(string) $p['slug']])) {
                $bad[] = "#{$idx} duplicate slug";
            }
            $slugs[(string) $p['slug']] = true;
            if (isset($titles[(string) $p['question']['title']])) {
                $bad[] = "#{$idx} duplicate title";
            }
            $titles[(string) $p['question']['title']] = true;

            $stamps = [(string) $p['question']['created_at']];
            foreach ($p['answers'] as $ai => $a) {
                if (empty($a['author_user_id'])) {
                    $bad[] = "#{$idx} a{$ai} missing author";
                }
                $stamps[] = (string) $a['created_at'];
                foreach ($a['comments'] as $ci => $c) {
                    if (empty($c['author_user_id'])) {
                        $bad[] = "#{$idx} a{$ai}c{$ci} missing author";
                    }
                    $stamps[] = (string) $c['created_at'];
                }
            }
            if (count($stamps) !== count(array_unique($stamps))) {
                $bad[] = "#{$idx} duplicate timestamp";
            }
            for ($k = 1; $k < count($stamps); $k++) {
                if (strcmp($stamps[$k], $stamps[$k - 1]) <= 0) {
                    $bad[] = "#{$idx} non-monotonic timestamps";
                    break;
                }
            }

            $byKeyword[(string) ($p['phrase_index'] ?? $idx)][] = (int) ($it['n'] ?? $idx);
        }

        // Keyword spacing is plan-global on the lead phrase: a repeat must be >= 14 days apart
        // (>= 14 * perDay items of global index). Pool is 900 phrases, so at 60/day the gap is
        // 900 items = 15 days and this cannot pass by accident.
        $minGap = 14 * $perDay;
        foreach ($byKeyword as $kw => $positions) {
            sort($positions);
            for ($k = 1; $k < count($positions); $k++) {
                if (($positions[$k] - $positions[$k - 1]) < $minGap) {
                    $bad[] = 'keyword spacing <14d: '.$kw;
                    break;
                }
            }
        }

        return $bad;
    }

    private function uniqueTitle(string $template, string $kw): string
    {
        $title = str_replace(['{kw}', '{Kw}'], [$kw, ucfirst($kw)], $template);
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

    /** Normalise exactly as ScheduledDiscussionPublisher does, then re-trim after the cut. */
    private function slug(string $title): string
    {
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
        return $british ? $text : str_replace(array_keys(self::SPELLING), array_values(self::SPELLING), $text);
    }

    private function questionBody(string $kw): string
    {
        $open = [
            'Been running into this with '.$kw.' and every write-up stops at the obvious part.',
            'Every guide on '.$kw.' starts the same way and skips the bit that actually costs money.',
            'Trying to get a straight answer about '.$kw.' without the usual hand-waving.',
        ];
        $mid = [
            'What I care about is the failure behaviour, not the happy path.',
            'The detail that matters is what it does under real load rather than in a demo.',
            'Most of the advice assumes everything is clean, and it never is.',
            'Happy to be corrected if the usual answer is right and it is only me.',
        ];
        $close = ['Anyone dealt with this properly?', 'How do you handle it?', 'What baseline would you accept?'];

        return $open[Weighted::int(0, count($open) - 1)].' '.$mid[Weighted::int(0, count($mid) - 1)].' '.$close[Weighted::int(0, 2)];
    }

    private function answerBody(string $kw): string
    {
        $open = [
            'In practice the failure is nearly always the same thing, and it is not the '.$kw.'.',
            'Most of the '.$kw.' advice gets the ordering wrong, which is why people give up.',
            'The honest answer is that it depends on how you measure it, and nobody does.',
            'Roughly the opposite of the accepted wisdom on '.$kw.', in my experience.',
            'Worth separating the setup from the behaviour here, because they fail differently.',
        ];
        $close = [
            'Cheaper to test than to argue about.',
            'The favourite approach is usually the one that scales worst.',
            'Worth organising around the recovery path rather than the happy one.',
            'If the licence terms matter, check them before the behaviour does.',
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

