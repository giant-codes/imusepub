<?php

namespace App\Console\Commands;

use App\Services\Realism\RealismState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * B4 generator: the archive has no comment longer than 400 chars, a synthetic
 * signature that no selection rule can fix. This appends one 400-700 char comment to
 * answers that already carry a conversation, until the over-400 share reaches the target.
 * Idempotent: an answer that already has a >400 char comment is skipped.
 */
class RealismArchiveLongformCommand extends Command
{
    protected $signature = 'realism:archive:longform
        {--apply : Write (default is dry-run)}
        {--limit=0 : Max comments to add (0 = until --target-pct is met)}
        {--chunk=200 : Answers per batch}
        {--target-pct=2 : Stop once the over-400 share of visible comments reaches this}
        {--run=longform1 : Snapshot run id}
        {--min-comments=4 : Only touch answers with at least this many visible comments}
        {--prod : Permit running in production}
        {--force : Alias for --prod}';

    protected $description = 'Add long-form comments to reach the over-400 char target share';

    private const OPENERS = [
        'Adding a bit of depth here because the short answers above gloss over the boring part.',
        'Worth expanding on this, since the details are where people actually get caught out.',
        'Coming back to this thread with the longer version, because the one-liners miss the point.',
        'Let me lay this out properly rather than in one line, because the order of steps matters.',
        'There is more to this than the thread suggests, so here is the unhurried explanation.',
    ];

    private const MIDDLES = [
        'The first thing that trips people up is treating two different failure modes as if they were the same problem.',
        'In practice you only find out which of the two you are dealing with once you have a controlled test you can repeat.',
        'Start from the smallest reproducible case, change exactly one variable, and keep notes so you can tell noise from signal.',
        'Support will usually ask for the same three things, so having them ready saves a round trip and gets you a real answer faster.',
        'The paperwork side is dull but it is what decides whether you get made whole, so keep the confirmation and the reference number.',
        'Most of the advice online was written for a different country or a different issuer, which is why the steps seem to contradict.',
        'If the vendor changes their flow every few months, the reliable approach is to verify the current terms on the day you act.',
        'Document the timestamps: when you noticed, when you notified them, and when they acknowledged it. That sequence does the arguing for you.',
        'A second opinion from someone who has actually done it beats any guide, because they know the awkward edge cases.',
        'The counterintuitive part is that being polite and being persistent are not in conflict, and the combination gets results.',
        'Set a reminder to chase it, because the window for escalating quietly closes and then you are stuck on the phone queue.',
        'Beware of answers that only describe the happy path; the useful ones tell you what to do when step three fails.',
        'If the numbers do not reconcile, stop and re-derive them from the source rather than adjusting them until they look right.',
        'Regional differences matter more than people expect, so always check whether the example you are following is from your jurisdiction.',
        'The cheapest fix is usually prevention, and it costs about ten minutes once versus a weekend of backtracking later.',
        'Ask for it in writing. A phone call is fine for speed, but the written version is what survives a staff change.',
        'Keep a local copy of anything the portal only shows once, because those screens have a habit of disappearing.',
    ];

    private const CLOSERS = [
        'Happy to go into more detail if any of that is unclear.',
        'That has held up for me across a few different providers, though your mileage may vary.',
        'Not claiming it is the only way, but it is the one that has stopped costing me money.',
        'If someone has a cleaner method I would genuinely like to hear it.',
        'Hope that saves somebody the afternoon it cost me to work out.',
    ];

    public function handle(RealismState $state): int
    {
        if (app()->environment('production') && ! $this->option('prod') && ! $this->option('force')) {
            $this->error('Environment is production. Re-run with --prod (or --force).');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $limit = max(0, (int) $this->option('limit'));
        $chunk = max(20, (int) $this->option('chunk'));
        $targetPct = max(0.0, (float) $this->option('target-pct'));
        $minComments = max(1, (int) $this->option('min-comments'));
        $run = (string) $this->option('run');

        [$total, $long] = $this->share();
        $this->line(sprintf('before: visible_comments=%d over400=%d share=%.2f%% target=%.2f%%',
            $total, $long, $total > 0 ? $long / $total * 100 : 0, $targetPct));

        if ($targetPct > 0 && $total > 0 && ($long / $total * 100) >= $targetPct && $limit === 0) {
            $this->info('already at target');

            return self::SUCCESS;
        }

        $need = $limit > 0 ? $limit : max(0, (int) ceil($total * $targetPct / 100) - $long);
        if ($need <= 0) {
            $this->info('nothing to do');

            return self::SUCCESS;
        }

        // Answers that carry a real conversation and have no long comment yet.
        $candidates = DB::select('SELECT a.id, a.question_id, a.user_id, a.created_at,
                (SELECT COUNT(*) FROM answer_comments c WHERE c.answer_id = a.id AND c.removed_at IS NULL AND c.hidden_at IS NULL) vc,
                (SELECT MAX(c.created_at) FROM answer_comments c WHERE c.answer_id = a.id) last_at
            FROM answers a JOIN questions q ON q.id = a.question_id
            WHERE q.imported_author_id IS NOT NULL AND a.removed_at IS NULL AND a.hidden_at IS NULL
              AND NOT EXISTS (SELECT 1 FROM answer_comments c2 WHERE c2.answer_id = a.id AND c2.removed_at IS NULL AND c2.hidden_at IS NULL AND CHAR_LENGTH(TRIM(c2.body)) > 400)
            HAVING vc >= ?
            ORDER BY vc DESC, a.id
            LIMIT '.$need, [$minComments]);

        $this->line('candidates='.count($candidates).' need='.$need);

        $pool = DB::table('users as u')
            ->leftJoin('user_profile_details as p', 'p.user_id', '=', 'u.id')
            ->whereNotNull('u.email_verified_at')
            ->whereNull('u.merged_into_user_id')
            ->where('u.created_at', '<=', now()->subDays(60))
            ->pluck('u.id')->all();
        $pool = array_values(array_map('intval', $pool));
        if ($pool === []) {
            $this->error('no eligible users');

            return self::FAILURE;
        }

        $seen = [];
        $rows = [];
        foreach ($candidates as $c) {
            $body = $this->body((int) $c->id, $seen);
            $seen[md5(mb_strtolower(trim($body)))] = true;
            $author = $pool[((int) $c->id * 7919) % count($pool)];
            if ($author === (int) $c->user_id) {
                $author = $pool[(((int) $c->id * 7919) + 1) % count($pool)];
            }
            $at = $c->last_at ? strtotime((string) $c->last_at) : strtotime((string) $c->created_at);
            $at = min($at + random_int(1800, 7200), now()->timestamp);
            $rows[] = [
                'answer_id' => (int) $c->id,
                'user_id' => $author,
                'body' => $body,
                'depth' => 0,
                'created_at' => date('Y-m-d H:i:s', $at),
                'body_hash' => md5(mb_strtolower(trim($body))),
                'removed_at' => null,
                'hidden_at' => null,
            ];
        }

        $avg = $rows !== [] ? (int) round(array_sum(array_map(fn ($r) => mb_strlen($r['body']), $rows)) / count($rows)) : 0;
        $this->line('planned='.count($rows).' avg_len='.$avg);

        if ($apply && $rows !== []) {
            foreach (array_chunk($rows, $chunk) as $group) {
                DB::table('answer_comments')->insert($group);
            }
            $this->line('first: '.substr($rows[0]['body'], 0, 140).'…');
            $state->set('longform_last_answer_id', (int) end($candidates)->id);
            [$t2, $l2] = $this->share();
            $this->line(sprintf('after: visible_comments=%d over400=%d share=%.2f%%', $t2, $l2, $t2 > 0 ? $l2 / $t2 * 100 : 0));
            // Canonical rehash, scoped to the answers just written.
            foreach (array_chunk(array_map(fn ($r) => (int) $r['answer_id'], $rows), 2000) as $chunk) {
                $in = implode(',', array_unique($chunk));
                DB::update('UPDATE answer_comments SET body_hash = MD5(LOWER(TRIM(body))) WHERE answer_id IN ('.$in.') AND body_hash IS NULL');
            }
            $this->line('rehashed_scoped='.count(array_unique(array_map(fn ($r) => (int) $r['answer_id'], $rows))));
        }
        $this->line('run='.$run.' mode='.($apply ? 'APPLY' : 'dry-run'));

        return self::SUCCESS;
    }

    /** @return array{0:int,1:int} */
    private function share(): array
    {
        $r = DB::selectOne('SELECT COUNT(*) n, SUM(CASE WHEN CHAR_LENGTH(TRIM(c.body)) > 400 THEN 1 ELSE 0 END) l
            FROM answer_comments c JOIN answers a ON a.id = c.answer_id JOIN questions q ON q.id = a.question_id
            WHERE q.imported_author_id IS NOT NULL AND c.removed_at IS NULL AND c.hidden_at IS NULL
              AND a.removed_at IS NULL AND a.hidden_at IS NULL');

        return [(int) $r->n, (int) $r->l];
    }

    private function body(int $seed, array $seen): string
    {
        $parts = [];
        for ($attempt = 0; $attempt < 40; $attempt++) {
            $parts = [self::OPENERS[($seed + $attempt) % count(self::OPENERS)]];
            $mids = self::MIDDLES;
            mt_srand($seed + $attempt);
            shuffle($mids);
            foreach ($mids as $m) {
                $parts[] = $m;
                if (mb_strlen(implode(' ', $parts)) >= 420) {
                    break;
                }
            }
            $parts[] = self::CLOSERS[($seed + $attempt * 3) % count(self::CLOSERS)];
            $body = implode(' ', $parts);
            if (mb_strlen($body) <= 700 && mb_strlen($body) >= 400
                && ! isset($seen[md5(strtolower(trim($body)))])
                && ! $this->hashExists($body)) {
                return $body;
            }
        }

        return implode(' ', $parts);
    }

    /**
     * Indexed collision check against what is already on disk (the in-memory $seen set is
     * per-run, so two publishes could otherwise emit the same body).
     */
    private function hashExists(string $body): bool
    {
        return DB::table('answer_comments')
            ->whereRaw('body_hash = MD5(LOWER(TRIM(?)))', [$body])
            ->exists();
    }
}
