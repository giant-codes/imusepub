<?php

namespace App\Console\Commands;

use App\Support\LikeCount;
use App\Support\Realism\DuplicateBodies;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Http;

/**
 * Reusable invariant checker. `--batch=<ids>` checks a published batch (with HTTP);
 * `--archive` runs the same DB invariants plus the archive acceptance counts across
 * all imported questions (DB-only, so it stays fast).
 */
class RealismVerifyCommand extends Command
{
    protected $signature = 'realism:verify {--batch= : Comma-separated published question ids} {--archive : Verify the whole imported archive} {--base= : Base URL override} {--sample-http=0 : For --archive, run HTTP checks on this many random items} {--since= : Only questions published on/after this date (Y-m-d)} {--prod : Accepted for convention — verify is read-only} {--force : Alias for --prod}';

    protected $description = 'Verify invariants on a published batch or the archive';

    public function handle(): int
    {
        $archive = (bool) $this->option('archive');
        $ids = $archive
            ? DB::table('questions')->whereNotNull('imported_author_id')->pluck('id')->map(fn ($i) => (int) $i)->all()
            : array_values(array_filter(array_map('intval', explode(',', (string) $this->option('batch')))));

        if ($ids === []) {
            $this->error('Pass --batch=<id,id,...> or --archive.');

            return self::FAILURE;
        }

        // --since scopes the archive to recently published questions, so a first run over 11k
        // items can be done a day at a time without a multi-hour pass.
        $since = trim((string) $this->option('since'));
        if ($since !== '') {
            $cut = Carbon::parse($since)->startOfDay()->format('Y-m-d H:i:s');
            $before = count($ids);
            $ids = DB::table('questions')->whereIn('id', $ids)->where('published_at', '>=', $cut)
                ->pluck('id')->map(fn ($i) => (int) $i)->all();
            $this->line("since {$cut}: {$before} → ".count($ids).' item(s)');
        }

        if ($ids === []) {
            $this->line('Verify passed: nothing published since '.$since.'.');

            return self::SUCCESS;
        }

        $base = rtrim((string) ($this->option('base') ?: app_url('')), '/');
        // --sample-http bounds the HTTP work in BOTH modes. The batch default is every item, which
        // for a 100-item day is ~600 requests (each item plus each author profile) and can push the
        // account into its per-user connection ceiling, 500ing and looking like a content failure.
        $httpSample = (int) $this->option('sample-http');
        if ($httpSample <= 0) {
            $httpSample = $archive ? 0 : count($ids);
        }
        $httpIds = $httpSample > 0 ? array_slice($ids, 0, $httpSample) : ($archive ? [] : $ids);

        $violations = [];
        $zeroOrphans = 0;

        // Payload map for the batch. A payload_version 2 item declares its own slug, counts,
        // authors and timestamps, so all of those become CONTRACT checks against it. Imported
        // archive rows have no scheduled row, so the map is simply empty there.
        $payloads = [];
        if (Schema::hasTable('scheduled_discussions')) {
            foreach (DB::table('scheduled_discussions')->whereIn('published_question_id', $ids)
                ->get(['published_question_id', 'payload']) as $row) {
                $p = json_decode((string) $row->payload, true);
                if (is_array($p)) {
                    $payloads[(int) $row->published_question_id] = $p;
                }
            }
        }

        // A payload_version 2 item that declared `answers: []` is a legitimate "quiet" item
        // (question + likes, terminal, never backfilled), so it must not count as an orphan.
        $declaredQuiet = [];
        foreach ($payloads as $pid => $p) {
            if (array_key_exists('answers', $p) && $p['answers'] === []) {
                $declaredQuiet[$pid] = true;
            }
        }

        foreach ($ids as $qid) {
            $q = DB::table('questions')->where('id', $qid)->first(['id', 'slug', 'user_id', 'created_at', 'published_at', 'updated_at']);
            if (! $q) {
                $violations[] = "#{$qid} missing row";

                continue;
            }

            // CONTRACT: an item's publish moment is its identity — the two must agree.
            if ((string) $q->created_at !== (string) $q->published_at) {
                $violations[] = "#{$qid} published_at != created_at";
            }

            if ($q->updated_at !== null && $q->published_at !== null && strtotime((string) $q->updated_at) < strtotime((string) $q->published_at)) {
                $violations[] = "#{$qid} updated_at < published_at";
            }

            if (DB::table('answers')->where('question_id', $qid)->where('created_at', '<', $q->published_at)->exists()) {
                $violations[] = "#{$qid} answer before published_at";
            }

            $answerCount = DB::table('answers')->where('question_id', $qid)->whereNull('hidden_at')->whereNull('removed_at')->whereNotNull('published_at')->count();
            if ($answerCount === 0 && ! isset($declaredQuiet[$qid])) {
                $zeroOrphans++;
            }

            // like parity (question + answers)
            if (DB::table('question_likes')->where('question_id', $qid)->count() !== LikeCount::question($qid)) {
                $violations[] = "#{$qid} question like parity mismatch";
            }
            foreach (DB::table('answers')->where('question_id', $qid)->pluck('id') as $aid) {
                if (DB::table('answer_likes')->where('answer_id', $aid)->count() !== LikeCount::answer((int) $aid)) {
                    $violations[] = "#{$qid} answer {$aid} like parity mismatch";
                }
            }

            // duplicate child timestamp
            $times = DB::table('answers')->where('question_id', $qid)->pluck('created_at')
                ->merge(DB::table('answer_comments as c')->join('answers as a', 'a.id', '=', 'c.answer_id')->where('a.question_id', $qid)->pluck('c.created_at'));
            if ($times->count() !== $times->unique()->count()) {
                $violations[] = "#{$qid} duplicate child timestamp";
            }

            // CONTRACT: the item must match the payload it was published from, exactly.
            $payload = $payloads[$qid] ?? null;
            if ($payload !== null) {
                if (isset($payload['slug']) && (string) $payload['slug'] !== (string) $q->slug) {
                    $violations[] = "#{$qid} slug != payload slug";
                }
                $wq = is_array($payload['question'] ?? null) ? $payload['question'] : [];
                if (isset($wq['author_user_id']) && (int) $q->user_id !== (int) $wq['author_user_id']) {
                    $violations[] = "#{$qid} question author != payload";
                }
                if (isset($wq['created_at']) && (string) $q->published_at !== (string) $wq['created_at']) {
                    $violations[] = "#{$qid} published_at != payload created_at";
                }
                if (array_key_exists('likes', $wq) && DB::table('question_likes')->where('question_id', $qid)->count() !== (int) $wq['likes']) {
                    $violations[] = "#{$qid} question likes != payload";
                }

                $wantA = is_array($payload['answers'] ?? null) ? $payload['answers'] : null;
                if ($wantA !== null) {
                    $gotA = DB::table('answers')->where('question_id', $qid)->orderBy('id')->get(['id', 'user_id', 'created_at']);
                    if ($gotA->count() !== count($wantA)) {
                        $violations[] = "#{$qid} answer count {$gotA->count()} != payload ".count($wantA);
                    }
                    foreach ($gotA as $i => $a) {
                        $w = $wantA[$i] ?? null;
                        if ($w === null) {
                            continue;
                        }
                        if ((int) $a->user_id !== (int) ($w['author_user_id'] ?? 0)) {
                            $violations[] = "#{$qid} answer {$i} author != payload";
                        }
                        if (isset($w['created_at']) && (string) $a->created_at !== (string) $w['created_at']) {
                            $violations[] = "#{$qid} answer {$i} created_at != payload";
                        }
                        if (array_key_exists('likes', $w) && DB::table('answer_likes')->where('answer_id', $a->id)->count() !== (int) $w['likes']) {
                            $violations[] = "#{$qid} answer {$i} likes != payload";
                        }

                        $gotC = DB::table('answer_comments')->where('answer_id', $a->id)->orderBy('id')->get(['id', 'user_id', 'created_at']);
                        $wantC = is_array($w['comments'] ?? null) ? $w['comments'] : [];
                        if ($gotC->count() !== count($wantC)) {
                            $violations[] = "#{$qid} answer {$i} reply count != payload";
                        }
                        foreach ($gotC as $k => $c) {
                            $wc = $wantC[$k] ?? null;
                            if ($wc === null) {
                                continue;
                            }
                            if ((int) $c->user_id !== (int) ($wc['author_user_id'] ?? 0)) {
                                $violations[] = "#{$qid} reply {$i}.{$k} author != payload";
                            }
                            if (isset($wc['created_at']) && (string) $c->created_at !== (string) $wc['created_at']) {
                                $violations[] = "#{$qid} reply {$i}.{$k} created_at != payload";
                            }
                            if (array_key_exists('likes', $wc) && DB::table('comment_likes')->where('comment_id', $c->id)->count() !== (int) $wc['likes']) {
                                $violations[] = "#{$qid} reply {$i}.{$k} likes != payload";
                            }
                        }
                    }
                }
            }

            // authors joined before the item (override wins over users.created_at)
            $authors = DB::table('answers')->where('question_id', $qid)->pluck('user_id')->push($q->user_id)->filter()->unique();
            foreach ($authors as $uid) {
                $joined = $this->joinedFor((int) $uid);
                if ($joined !== null && strtotime((string) $joined) > strtotime((string) $q->published_at)) {
                    $violations[] = "#{$qid} author {$uid} joined after item";
                }
            }
        }

        // ── CORPUS rules. These describe the shape of a corpus, not one item, so they only FAIL
        // on --archive. On a --batch day they are reported as shape= and never fail: a 100-item
        // day drawn from one cluster could otherwise never satisfy a corpus expectation.
        $singleRequired = (int) floor(count($ids) * 3 / 20);
        $singles = 0;
        foreach ($ids as $qid) {
            $count = DB::table('answers')->where('question_id', $qid)->whereNull('hidden_at')->whereNull('removed_at')->whereNotNull('published_at')->count();
            if ($count === 1) {
                $singles++;
            }
        }

        $shape = sprintf(
            'shape=%s zero-answer %d, single-answer %d/%d',
            $archive ? 'corpus' : 'informational',
            $zeroOrphans,
            $singles,
            count($ids)
        );
        $this->line($shape);

        if ($archive) {
            if ($singleRequired > 0 && $singles < $singleRequired) {
                $violations[] = "only {$singles} single-answer items (need {$singleRequired} for ".count($ids).' items)';
            }
            if ($zeroOrphans > 0) {
                $violations[] = "{$zeroOrphans} answer-less item(s) — every question must have >=1 answer";
            }
        }

        if (! $archive || $httpIds !== []) {
            $violations = array_merge($violations, $this->httpChecks($httpIds, $base, $archive));
        }

        if ($archive) {
            $violations = array_merge($violations, $this->archiveCounts());
        }

        if ($violations === []) {
            $this->info('Verify passed for '.count($ids).' item(s)'.($archive ? ' (archive)'.' — zero orphans: '.$zeroOrphans : '').'.');

            return self::SUCCESS;
        }

        foreach (array_slice($violations, 0, 40) as $v) {
            $this->error($v);
        }
        if (count($violations) > 40) {
            $this->error('… '.(count($violations) - 40).' more');
        }
        $this->error('Verify failed: '.count($violations).' violation(s).');

        return self::FAILURE;
    }

    /**
     * @param  list<int>  $ids
     * @return list<string>
     */
    /** @var array<int,string>|null */
    private ?array $overrideMap = null;

    /** @var array<int,string>|null */
    private ?array $joinMap = null;

    /** Preloaded once: realism_authors.id -> joined_at_override. */
    private function joinedFor(int $uid): ?string
    {
        if ($this->overrideMap === null) {
            $this->overrideMap = Schema::hasColumn('realism_authors', 'joined_at_override')
                ? DB::table('realism_authors')->whereNotNull('joined_at_override')->pluck('joined_at_override', 'user_id')->all()
                : [];
        }
        if ($this->joinMap === null) {
            $this->joinMap = DB::table('users')->pluck('created_at', 'id')->all();
        }

        return $this->overrideMap[$uid] ?? $this->joinMap[$uid] ?? null;
    }

    private function httpChecks(array $ids, string $base, bool $archive): array
    {
        $violations = [];
        $mainXml = @file_get_contents(public_path('sitemap-main.xml'));

        foreach ($ids as $qid) {
            $q = DB::table('questions')->where('id', $qid)->first(['id', 'slug', 'user_id', 'published_at']);
            if (! $q) {
                continue;
            }

            if ($mainXml !== false && ! str_contains((string) $mainXml, '/'.$q->slug)) {
                $violations[] = "#{$qid} slug not present in sitemap-main.xml";
            }

            $response = retry(2, fn () => Http::timeout(30)->get($base.'/'.$q->slug), 200, fn ($e) => true);
            if ($response->status() !== 200) {
                $violations[] = "#{$qid} slug {$q->slug} returned {$response->status()}";
            } else {
                $html = $response->body();
                foreach (['scheduled', 'upcoming', 'draft'] as $word) {
                    if (stripos($html, $word) !== false) {
                        $violations[] = "#{$qid} rendered HTML contains '{$word}'";
                    }
                }
                if (! str_contains($html, '"datePublished":"'.date(DATE_ATOM, strtotime((string) $q->published_at)).'"')) {
                    $violations[] = "#{$qid} datePublished != published_at";
                }
            }

            $authors = DB::table('answers')->where('question_id', $qid)->pluck('user_id')->push($q->user_id)->filter()->unique();
            foreach ($authors as $uid) {
                $name = DB::table('users')->where('id', $uid)->value('username');
                if (! $name) {
                    continue;
                }
                $status = Http::timeout(30)->get($base.'/user/'.rawurlencode($name))->status();
                if ($status !== 200) {
                    $violations[] = "#{$qid} /user/{$name} returned {$status}";
                }
            }
        }

        return $violations;
    }

    /** Archive-wide acceptance counts (DB only). @return list<string> */
    private function archiveCounts(): array
    {
        $violations = [];
        $imported = DB::table('questions')->whereNotNull('imported_author_id');

        $collisions = (int) (DB::selectOne(
            'SELECT COUNT(*) AS c FROM (SELECT question_id, created_at FROM answers WHERE published_at IS NOT NULL AND hidden_at IS NULL GROUP BY question_id, created_at HAVING COUNT(*) > 1) x'
        )->c ?? 0);
        if ($collisions > 0) {
            $violations[] = "archive: {$collisions} same-second child group(s)";
        }

        $negative = (int) (DB::selectOne(
            'SELECT COUNT(*) AS c FROM answers a JOIN questions q ON q.id = a.question_id WHERE a.created_at < q.published_at'
        )->c ?? 0);
        if ($negative > 0) {
            $violations[] = "archive: {$negative} answer(s) before their question";
        }

        $badUpdated = (int) (clone $imported)->whereColumn('updated_at', '<', 'published_at')->count();
        if ($badUpdated > 0) {
            $violations[] = "archive: {$badUpdated} question(s) with updated_at < published_at";
        }

        // Duplicate bodies are judged on the VISIBLE scope: hidden rows keep whatever the
        // import gave them and are cleaned by `realism:archive:dedupe --scope=all`, which is
        // a multi-hour pass. The label says so, so a green verify is honest rather than
        // silently narrowed. The predicate itself is shared with dedupe (DuplicateBodies) so
        // the two can never disagree on what a duplicate is.
        $dupAnswers = DuplicateBodies::countGroups('answers', true);
        if ($dupAnswers > 0) {
            $violations[] = "archive: {$dupAnswers} duplicated answer body string(s) (visible scope)";
        }

        $dupComments = DuplicateBodies::countGroups('answer_comments', true);
        if ($dupComments > 0) {
            $violations[] = "archive: {$dupComments} duplicated comment body string(s) (visible scope)";
        }

        // engagement_score staleness: recompute a sample and fail if any drifts >10%.
        // Archive-only (a batch of 10 can legitimately be mid-recompute).
        $stale = 0;
        $sample = DB::table('questions')->whereNotNull('imported_author_id')
            ->inRandomOrder()->limit(50)->pluck('id');
        if ($sample->isNotEmpty()) {
            $fresh = DB::select('SELECT q.id, q.engagement_score stored, COALESCE((
                    SELECT 2 * COUNT(DISTINCT a.user_id) + COUNT(al.answer_id)
                    FROM answers a LEFT JOIN answer_likes al ON al.answer_id = a.id
                    WHERE a.question_id = q.id AND a.published_at IS NOT NULL
                      AND a.published_at <= NOW() AND a.hidden_at IS NULL AND a.removed_at IS NULL
                ), 0) AS fresh FROM questions q WHERE q.id IN ('.implode(',', $sample->map(fn ($i) => (int) $i)->all()).')');
            foreach ($fresh as $row) {
                $diff = abs((int) $row->fresh - (int) $row->stored);
                if ($diff > max(1, (int) round((int) $row->stored * 0.10))) {
                    $stale++;
                }
            }
        }
        if ($stale > 0) {
            $violations[] = "archive: {$stale}/50 sampled engagement_score values are stale (>10% drift) — run engagement:recompute";
        }

        // Same rule for the /people directory counts, which are a second denormalised pair.
        $staleUsers = 0;
        $userSample = DB::table('users')->whereNotNull('email_verified_at')->inRandomOrder()->limit(50)->pluck('id');
        if ($userSample->isNotEmpty()) {
            $freshUsers = DB::select('SELECT u.id, u.question_count qc, u.answer_count ac,
                    (SELECT COUNT(*) FROM questions q WHERE q.user_id = u.id AND q.published_at IS NOT NULL
                       AND q.published_at <= NOW() AND q.hidden_at IS NULL) AS fresh_q,
                    (SELECT COUNT(*) FROM answers a JOIN questions q2 ON q2.id = a.question_id
                       WHERE a.user_id = u.id AND a.published_at IS NOT NULL AND a.published_at <= NOW()
                         AND a.hidden_at IS NULL AND a.removed_at IS NULL
                         AND q2.published_at IS NOT NULL AND q2.published_at <= NOW() AND q2.hidden_at IS NULL) AS fresh_a
                FROM users u WHERE u.id IN ('.implode(',', $userSample->map(fn ($i) => (int) $i)->all()).')');
            foreach ($freshUsers as $row) {
                $drift = abs((int) $row->fresh_q - (int) $row->qc) > max(1, (int) round((int) $row->qc * 0.10))
                    || abs((int) $row->fresh_a - (int) $row->ac) > max(1, (int) round((int) $row->ac * 0.10));
                if ($drift) {
                    $staleUsers++;
                }
            }
        }
        if ($staleUsers > 0) {
            $violations[] = "archive: {$staleUsers}/50 sampled users directory counts are stale (>10% drift) — run directory:recompute";
        }

        $total = max(1, (int) (clone $imported)->count());

        $zero = (int) (clone $imported)->whereRaw('(SELECT COUNT(*) FROM answers a WHERE a.question_id = questions.id AND a.hidden_at IS NULL AND a.published_at IS NOT NULL) = 0')->count();
        if ($zero > 0) {
            $violations[] = "archive: {$zero} answer-less question(s)";
        }

        $singles = (int) (clone $imported)->whereRaw('(SELECT COUNT(*) FROM answers a WHERE a.question_id = questions.id AND a.hidden_at IS NULL AND a.published_at IS NOT NULL) = 1')->count();
        $singleRate = $singles / $total;
        if ($singleRate < 0.20 || $singleRate > 0.24) {
            $violations[] = sprintf('archive single-answer rate %.1f%% outside 20-24%%', $singleRate * 100);
        }

        $answers = max(1, (int) DB::table('answers')->whereNull('hidden_at')->whereNull('removed_at')->count());
        $links = (int) DB::table('answers')->whereNull('hidden_at')->whereNull('removed_at')->where('body', 'like', '%cardexmarket.shop%')->count();
        if ($links / $answers > (1 / 6) + 0.001) {
            $violations[] = sprintf('archive marketplace link ratio %.3f above 1/6', $links / $answers);
        }

        $this->line(sprintf(
            'archive: %d items, zero-answer %d, single-answer %.1f%%, collisions %d, negative gaps %d, updated<published %d, dup answers %d, dup comments %d, link ratio %.3f',
            $total, $zero, $singleRate * 100, $collisions, $negative, $badUpdated, $dupAnswers, $dupComments, $links / $answers
        ));

        return $violations;
    }
}
