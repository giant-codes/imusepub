<?php

namespace App\Services\Realism;

use App\Support\Realism\Weighted;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Owns the eligible-author roster. Every author is a real `users` row.
 *
 * Eligibility is deliberately strict: verified, not merged, joined long enough to
 * predate any backfill, not staff, not a moderator, not banned/suspended/deleted.
 */
class RosterService
{
    public function __construct(
        private VoiceRenderer $voice,
        private RealismState $state,
        private AvatarFactory $avatars,
    ) {}

    /** In-memory roster, primed once per command run (no per-pick query). */
    private ?array $cache = null;

    /** @var array<int,array<string,mixed>> user_id => roster row */
    private array $cacheIndex = [];

    /** @var array<int,bool> eligible user ids */
    private array $eligibleIds = [];

    /** @var array<int,list<\Illuminate\Support\Carbon>> user_id => seeded timestamps in window */
    private array $cacheSeedTimes = [];

    private bool $primed = false;

    /** Load the eligible roster and seed history once. Idempotent. */
    public function prime(): void
    {
        if ($this->primed) {
            return;
        }
        $this->primed = true;

        $this->eligibleIds = $this->eligibleQuery()->pluck('id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])->all();

        if (! Schema::hasTable('realism_authors')) {
            $this->cache = [];

            return;
        }

        $this->cache = DB::table('realism_authors as ra')
            ->join('users as u', 'u.id', '=', 'ra.user_id')
            ->where('ra.active', true)
            ->select('ra.user_id', 'ra.tier', 'ra.voice_profile', 'ra.topic_affinity', 'ra.last_seeded_at', 'u.username', 'u.created_at as joined_at')
            ->get()
            ->map(fn ($r) => [
                'user_id' => (int) $r->user_id,
                'username' => (string) $r->username,
                'tier' => (string) $r->tier,
                'voice' => json_decode((string) $r->voice_profile, true) ?: [],
                'affinity' => json_decode((string) $r->topic_affinity, true) ?: [],
                'last_seeded_at' => $r->last_seeded_at ? \Illuminate\Support\Carbon::parse($r->last_seeded_at) : null,
                'joined_at' => \Illuminate\Support\Carbon::parse($r->joined_at),
            ])
            ->all();

        foreach ($this->cache as $row) {
            $this->cacheIndex[$row['user_id']] = $row;
        }

        foreach ((array) $this->state->get('seed_times', []) as $uid => $list) {
            $this->cacheSeedTimes[(int) $uid] = array_map(fn ($iso) => \Illuminate\Support\Carbon::parse($iso), (array) $list);
        }
    }

    /** Base eligibility: a real, active, non-staff account old enough to predate a backfill. */
    public function eligibleQuery(): Builder
    {
        $minDays = (int) config('realism.roster.min_account_age_days', 60);

        return DB::table('users as u')
            ->leftJoin('user_profile_details as p', 'p.user_id', '=', 'u.id')
            ->whereNotNull('u.email_verified_at')
            ->whereNull('u.merged_into_user_id')
            ->where('u.created_at', '<=', now()->subDays($minDays))
            ->where(fn (Builder $w) => $w->whereNull('p.account_status')->orWhereNotIn('p.account_status', ['banned', 'suspended', 'deleted']))
            ->whereNotExists(fn (Builder $s) => $s->selectRaw('1')->from('admin_accounts as ad')->whereRaw('LOWER(ad.email) = LOWER(u.email)'))
            ->whereNotExists(fn (Builder $s) => $s->selectRaw('1')->from('moderation_permissions as m')->whereColumn('m.user_id', 'u.id'))
            ->select('u.id', 'u.username', 'u.created_at', 'u.profile_image', 'p.bio', 'p.country_code');
    }

    public function eligibleCount(): int
    {
        return $this->eligibleQuery()->count();
    }

    /** Eligible users who already answered at least once — the roster pool. */
    private function poolQuery(): Builder
    {
        return $this->eligibleQuery()
            ->whereExists(fn (Builder $s) => $s->selectRaw('1')->from('answers as a')
                ->whereColumn('a.user_id', 'u.id')->whereNull('a.hidden_at')->whereNotNull('a.published_at'));
    }

    public function isEligible(int $userId): bool
    {
        $this->prime();

        return isset($this->eligibleIds[$userId]);
    }

    public function isActive(int $userId): bool
    {
        return Schema::hasTable('realism_authors')
            && DB::table('realism_authors')->where('user_id', $userId)->where('active', true)->exists();
    }

    /**
     * Roster entry (with voice) for one user, or null when they are not on the roster.
     *
     * @return array{user_id:int,username:string,voice:array<string,mixed>}|null
     */
    public function authorFor(int $userId): ?array
    {
        $this->prime();
        $row = $this->cacheIndex[$userId] ?? null;
        if ($row === null) {
            return null;
        }

        return [
            'user_id' => $row['user_id'],
            'username' => $row['username'],
            'voice' => $row['voice'],
        ];
    }

    /**
     * Build (or top up) the roster. Idempotent: existing rows are preserved and only
     * new eligible users are added.
     *
     * @return array{added:int,total:int,eligible:int}
     */
    public function ensureRoster(?int $limit = null): array
    {
        if (! Schema::hasTable('realism_authors')) {
            throw new RuntimeException('Run the realism migrations first (realism_authors is missing).');
        }

        $eligible = $this->eligibleCount();
        $min = (int) config('realism.roster.min_eligible_users', 60);
        if ($eligible < $min) {
            throw new RuntimeException("Eligible pool is {$eligible}, below the {$min} threshold.");
        }

        $existing = DB::table('realism_authors')->pluck('user_id')->all();
        $pool = $this->poolQuery()
            ->when($existing !== [], fn (Builder $q) => $q->whereNotIn('u.id', $existing))
            ->when($limit, fn (Builder $q) => $q->limit($limit))
            ->get();

        $affinityMap = $this->affinityMap($pool->pluck('id')->all());
        $added = 0;

        foreach ($pool as $user) {
            $tier = $this->drawTier();
            $voice = $this->voice->makeProfile();
            $affinity = array_slice($affinityMap[(int) $user->id] ?? [], 0, (int) config('realism.roster.affinity_categories', 6));
            $affinityNames = $this->topicNames($affinity);

            DB::table('realism_authors')->insert([
                'user_id' => (int) $user->id,
                'topic_affinity' => json_encode($affinity, JSON_THROW_ON_ERROR),
                'voice_profile' => json_encode($voice, JSON_THROW_ON_ERROR),
                'tier' => $tier,
                'seeded_answer_count' => 0,
                'last_seeded_at' => null,
                'bio_override' => trim((string) $user->bio) === '' ? $this->voice->renderBio($voice, $affinityNames) : null,
                'avatar_ref' => trim((string) $user->profile_image) === '' ? $this->avatars->ensure((string) $user->username) : null,
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $added++;
        }

        return ['added' => $added, 'total' => DB::table('realism_authors')->count(), 'eligible' => $eligible];
    }

    private function drawTier(): string
    {
        return (string) Weighted::pick([15 => 'core', 35 => 'mid', 50 => 'tail'], 'mid');
    }

    /**
     * topic affinity per user, inferred from the categories of their answers, batched
     * so the roster build is not N+1.
     *
     * @param  list<int>  $userIds
     * @return array<int, list<int>>
     */
    private function affinityMap(array $userIds): array
    {
        $map = [];
        foreach (array_chunk($userIds, 500) as $chunk) {
            $rows = DB::table('answers as a')
                ->join('question_topics as qt', 'qt.question_id', '=', 'a.question_id')
                ->whereIn('a.user_id', $chunk)
                ->whereNull('a.hidden_at')
                ->selectRaw('a.user_id, qt.topic_id, COUNT(*) AS c')
                ->groupBy('a.user_id', 'qt.topic_id')
                ->get();
            foreach ($rows as $row) {
                $map[(int) $row->user_id][(int) $row->topic_id] = (int) $row->c;
            }
        }
        foreach ($map as $userId => $counts) {
            arsort($counts);
            $map[$userId] = array_map('intval', array_keys($counts));
        }

        return $map;
    }

    /** @param  list<int>  $topicIds  @return list<string> */
    public function topicNames(array $topicIds): array
    {
        if ($topicIds === []) {
            return [];
        }

        return DB::table('topics')->whereIn('id', $topicIds)
            ->orderByRaw('FIELD(id, '.implode(',', array_map('intval', $topicIds)).')')
            ->pluck('name')->all();
    }

    /**
     * Choose $count distinct authors for an item, weighted by tier and biased to
     * authors whose affinity matches the item's category.
     *
     * @param  list<int>  $topicIds
     * @return list<array{user_id:int,username:string,tier:string,voice:array<string,mixed>}>
     */
    public function pick(int $count, array $topicIds, \Illuminate\Support\Carbon $at, array $exclude = []): array
    {
        $this->prime();
        $count = max(1, $count);
        $windowDays = (int) config('realism.roster.seed_window_days', 7);
        $cap = (int) config('realism.roster.max_seeded_answers_per_window', 3);
        $cooldownMinutes = (int) config('realism.roster.cooldown_hours', 6) * 60;
        $affinityShare = (float) config('realism.roster.affinity_share', 0.80);
        $tierWeight = (array) config('realism.roster.tier_weight', ['core' => 60, 'mid' => 30, 'tail' => 10]);
        $tailNeedsAffinity = (bool) config('realism.roster.tail_requires_affinity', true);

        if ($this->cache === []) {
            throw new RuntimeException('Realism roster is empty — run realism:roster first.');
        }

        $excludeSet = array_flip(array_map('intval', $exclude));
        $windowFrom = $at->copy()->subDays($windowDays);
        $cooldownBefore = $at->copy()->subMinutes($cooldownMinutes);

        $build = function (bool $strictTail) use ($excludeSet, $at, $windowFrom, $cooldownBefore, $cap, $tailNeedsAffinity): array {
            $pool = [];
            foreach ($this->cache as $row) {
                if (isset($excludeSet[$row['user_id']])) {
                    continue;
                }
                if ($row['joined_at']->greaterThan($at)) {
                    continue;
                }
                if ($strictTail && $tailNeedsAffinity && $row['tier'] === 'tail' && $row['affinity'] === []) {
                    continue;
                }
                $recent = 0;
                foreach ($this->cacheSeedTimes[$row['user_id']] ?? [] as $seedAt) {
                    if ($seedAt->greaterThanOrEqualTo($windowFrom)) {
                        $recent++;
                    }
                }
                if ($recent >= $cap) {
                    continue;
                }
                if ($row['last_seeded_at'] !== null && $row['last_seeded_at']->greaterThan($cooldownBefore)) {
                    continue;
                }
                $pool[] = $row;
            }

            return $pool;
        };

        $pool = $build(true);
        if ($pool === []) {
            // Hardening: tail authors with no stored affinity are skipped by design, but if the
            // whole pool is tail-with-no-affinity the item would otherwise be marked 'failed'.
            // Relax only the affinity rule — cap and cooldown still hold.
            $pool = $build(false);
        }

        if ($pool === []) {
            throw new RuntimeException('No eligible realism authors after cap/cooldown filtering.');
        }

        $picked = [];
        $remaining = $pool;
        for ($i = 0; $i < $count && $remaining !== []; $i++) {
            $affinityPool = array_values(array_filter($remaining, fn ($row) => array_intersect($row['affinity'], $topicIds) !== []));
            $band = (Weighted::chance($affinityShare) && $affinityPool !== []) ? $affinityPool : $remaining;
            $choice = $this->weightedPick($band, $tierWeight);
            $picked[] = [
                'user_id' => $choice['user_id'],
                'username' => $choice['username'],
                'tier' => $choice['tier'],
                'voice' => $choice['voice'],
            ];
            $remaining = array_values(array_filter($remaining, fn ($row) => $row['user_id'] !== $choice['user_id']));
        }

        return $picked;
    }

    /** @param  list<array<string,mixed>>  $band  @param  array<string,int>  $tierWeight */
    private function weightedPick(array $band, array $tierWeight): array
    {
        $band = array_values($band);
        $total = 0;
        foreach ($band as $row) {
            $total += max(1, (int) ($tierWeight[$row['tier']] ?? 10));
        }
        $roll = random_int(1, max(1, $total));
        $run = 0;
        foreach ($band as $row) {
            $run += max(1, (int) ($tierWeight[$row['tier']] ?? 10));
            if ($roll <= $run) {
                return $row;
            }
        }

        return $band[array_key_last($band)];
    }

    public function recordSeeded(int $userId, \Illuminate\Support\Carbon $at): void
    {
        $this->prime();

        DB::table('realism_authors')->where('user_id', $userId)->update([
            'seeded_answer_count' => DB::raw('seeded_answer_count + 1'),
            'last_seeded_at' => $at,
            'updated_at' => now(),
        ]);
        $this->state->recordSeed($userId, $at);

        // Keep the in-memory cache consistent for the rest of this run.
        if (isset($this->cacheIndex[$userId])) {
            $this->cacheIndex[$userId]['last_seeded_at'] = $at->copy();
        }
        $this->cacheSeedTimes[$userId][] = $at->copy();
    }

    /**
     * Random active roster users for likes — no window cap, distinct from $exclude.
     *
     * @param  list<int>  $exclude
     * @return list<array{user_id:int,username:string,joined_at:\Illuminate\Support\Carbon}>
     */
    public function sampleUsers(int $count, array $exclude = []): array
    {
        $count = max(0, $count);
        if ($count === 0) {
            return [];
        }
        $this->prime();

        $excludeSet = array_flip(array_map('intval', $exclude));
        $pool = array_values(array_filter($this->cache, fn ($row) => ! isset($excludeSet[$row['user_id']])));
        if (count($pool) > $count) {
            shuffle($pool);
            $pool = array_slice($pool, 0, $count);
        }

        return array_map(fn ($row) => [
            'user_id' => $row['user_id'],
            'username' => $row['username'],
            'joined_at' => $row['joined_at'],
        ], $pool);
    }

    /**
     * Give roster authors with a thin history a plausible prior-answer trail, spread
     * over the last few months and always after their join date. Idempotent.
     *
     * @return array{users:int,answers:int}
     */
    public function backfill(?int $userLimit = null): array
    {
        $below = (int) config('realism.roster.backfill_below', 12);
        $min = (int) config('realism.roster.backfill_min', 12);
        $max = (int) config('realism.roster.backfill_max', 25);
        $monthsMin = (int) config('realism.roster.backfill_months_min', 4);
        $monthsMax = (int) config('realism.roster.backfill_months_max', 10);

        $authors = DB::table('realism_authors as ra')
            ->join('users as u', 'u.id', '=', 'ra.user_id')
            ->where('ra.active', true)
            ->whereRaw('(SELECT COUNT(*) FROM answers a WHERE a.user_id = ra.user_id AND a.hidden_at IS NULL AND a.published_at IS NOT NULL) < ?', [$below])
            ->select('ra.user_id', 'ra.voice_profile', 'u.username', 'u.created_at as joined_at')
            ->when($userLimit, fn ($q) => $q->limit($userLimit))
            ->get();

        $candidates = $this->backfillQuestions();
        if ($candidates === []) {
            return ['users' => 0, 'answers' => 0];
        }

        $log = app(PhraseLog::class);
        $usersTouched = 0;
        $answers = 0;

        foreach ($authors as $author) {
            $voice = json_decode((string) $author->voice_profile, true) ?: [];
            $existing = (int) DB::table('answers')->where('user_id', $author->user_id)->whereNull('hidden_at')->count();
            $target = Weighted::int($min, $max);
            $need = $target - $existing;
            if ($need <= 0) {
                continue;
            }

            $joined = \Illuminate\Support\Carbon::parse($author->joined_at);
            $start = $joined->copy()->addDays(7);
            $floor = now()->copy()->subMonths(Weighted::int($monthsMin, $monthsMax));
            if ($floor->greaterThan($start)) {
                $start = $floor;
            }
            $end = now()->copy()->subDays(2);
            $span = max(86400, $end->timestamp - $start->timestamp);

            for ($i = 0; $i < $need; $i++) {
                $offset = (int) round($span * (($i + Weighted::fraction()) / $need));
                $date = $start->copy()->addSeconds(min($offset, $span));
                $question = $this->pickBackfillQuestion($candidates, (int) $author->user_id, $date);
                if ($question === null) {
                    continue;
                }
                $body = $this->uniqueBody($log, $voice, (string) $question->title, (string) $question->topic);
                $answerId = DB::table('answers')->insertGetId([
                    'question_id' => (int) $question->id,
                    'user_id' => (int) $author->user_id,
                    'media_json' => null,
                    'body' => $body,
                    'edited_once' => 0,
                    'authored_by_ai' => 0,
                    'created_at' => $date,
                    'audience' => 'public',
                    'published_at' => $date,
                    'hidden_at' => null,
                ]);
                $log->remember('answer', $body, (int) $answerId);
                $answers++;
            }
            $usersTouched++;
        }

        return ['users' => $usersTouched, 'answers' => $answers];
    }

    /** @return list<object{id:int,title:string,topic:string}> */
    private function backfillQuestions(): array
    {
        return DB::table('questions as q')
            ->where('q.audience', 'public')->whereNull('q.hidden_at')->whereNotNull('q.published_at')
            ->selectRaw("q.id, q.title, (SELECT t.name FROM question_topics qt JOIN topics t ON t.id = qt.topic_id WHERE qt.question_id = q.id ORDER BY t.id LIMIT 1) AS topic")
            ->orderByRaw('RAND()')->limit(800)->get()->all();
    }

    /** @param  list<object>  $candidates */
    private function pickBackfillQuestion(array $candidates, int $userId, \Illuminate\Support\Carbon $date): ?object
    {
        foreach ((array) array_rand($candidates, min(8, count($candidates))) as $idx) {
            $question = $candidates[$idx];
            if (DB::table('answers')->where('question_id', $question->id)->where('user_id', $userId)->exists()) {
                continue;
            }

            return $question;
        }

        return $candidates[0] ?? null;
    }

    /** @param  array<string,mixed>  $voice */
    private function uniqueBody(PhraseLog $log, array $voice, string $title, string $topic): string
    {
        $attempts = 0;
        do {
            $body = $this->voice->renderAnswer($voice, ['topic' => $topic ?: 'this', 'title' => $title]);
        } while ($log->isDuplicate('answer', $body) && $attempts++ < 3);

        return $body;
    }
}
