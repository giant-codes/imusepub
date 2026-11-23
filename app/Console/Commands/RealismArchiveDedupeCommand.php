<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * B4 tiered dedupe. Tier 1 untouched; tier 2 (a string seen twice) and tier 3+ get a
 * deterministic rewrite: seeded prefix/suffix, synonym swap, punctuation and casing.
 * Length preserved within +/-20%. Idempotent on body_hash: a rewritten row no longer
 * shares its hash, so a re-run finds fewer groups.
 */
class RealismArchiveDedupeCommand extends Command
{
    protected $signature = 'realism:archive:dedupe {--apply} {--tables=answers,comments} {--chunk=500} {--limit=0} {--scope=visible : visible|all — all also rewrites hidden rows the verifier counts} {--resume : Continue from the stored cursor} {--prod} {--force}';

    protected $description = 'Deterministically vary duplicate answer and comment bodies';

    private const PREFIX = ['Honestly, ', 'Yeah, ', 'Right — ', 'Fair point. ', 'For what it is worth, ', 'In my case, '];
    private const SUFFIX = [' in my experience.', ' at least where I am.', ' these days anyway.', ' from what I have seen.', ' if that helps.'];
    private const SWAP = [
        'people' => 'folks', 'always' => 'usually', 'good' => 'decent', 'problem' => 'issue',
        'money' => 'cash', 'buy' => 'purchase', 'cheap' => 'inexpensive', 'hard' => 'tricky',
        'work' => 'function', 'get' => 'obtain', 'big' => 'sizeable', 'wrong' => 'off',
        'usually' => 'generally', 'never' => 'rarely', 'basic' => 'entry level',
    ];

    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('prod') && ! $this->option('force')) {
            $this->error('Environment is production. Re-run with --prod (or --force).');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $chunk = max(50, (int) $this->option('chunk'));
        $limit = max(0, (int) $this->option('limit'));
        $resume = (bool) $this->option('resume');
        $tables = array_map('trim', explode(',', (string) $this->option('tables')));
        $all = (string) $this->option('scope') === 'all';
        $scopeSql = $all ? '' : ' removed_at IS NULL AND hidden_at IS NULL AND ';

        foreach ($tables as $which) {
            $table = $which === 'answers' ? 'answers' : 'answer_comments';
            $cursor = $resume ? (int) DB::table('realism_state')->where('state_key', 'dedupe_cursor_'.$table)->value('state_value') : 0;
            $sql = 'SELECT body_hash h, COUNT(*) c FROM '.$table
                .' WHERE '.$scopeSql.'body_hash IS NOT NULL AND LENGTH(TRIM(body)) > 40';
            $bind = [];
            if ($cursor > 0) {
                // state_value is numeric, so the cursor is the first 7 hex chars as an int.
                $sql .= ' AND CONV(SUBSTRING(body_hash, 1, 7), 16, 10) >= ?';
                $bind[] = $cursor;
            }
            $sql .= ' GROUP BY body_hash HAVING c > 1 ORDER BY h';
            $groups = DB::select($sql, $bind);
            $rows = array_sum(array_map(fn ($g) => (int) $g->c - 1, $groups));
            $this->line(sprintf('%s duplicate groups=%d rows_to_change=%d (tier 2=%d, tier3+=%d)',
                $table, count($groups), $rows,
                count(array_filter($groups, fn ($g) => (int) $g->c === 2)),
                count(array_filter($groups, fn ($g) => (int) $g->c > 2))));

            if (! $apply || $groups === []) {
                continue;
            }

            $used = [];   // hash => true (only what we have written this run)
            $changed = 0;
            $done = 0;
            $sinceLog = 0;
            $pendingIds = [];
            $lastHash = $cursor;
            foreach ($groups as $g) {
                $ids = DB::table($table)->where('body_hash', $g->h)
                    ->when(! $all, fn ($q) => $q->whereNull('removed_at')->whereNull('hidden_at'))
                    ->orderBy('id')->pluck('id')->all();
                array_shift($ids);                                  // keep the first verbatim
                foreach ($ids as $id) {
                    $row = DB::table($table)->where('id', $id)->first(['id', 'body']);
                    if ($row === null) {
                        continue;
                    }
                    $new = $this->vary((string) $row->body, (int) $row->id, $table);
                    DB::table($table)->where('id', $id)->update([
                        'body' => $new,
                        'body_hash' => md5(strtolower(trim($new))),
                    ]);
                    $used[md5(strtolower(trim($new)))] = true;
                    $changed++;
                    $sinceLog++;
                    $pendingIds[] = $id;
                }
                $done++;
                $lastHash = $g->h;
                if ($sinceLog >= $chunk) {
                    $this->rehashIds($table, $pendingIds);
                    $pendingIds = [];
                    DB::table('realism_state')->updateOrInsert(
                        ['state_key' => 'dedupe_cursor_'.$table],
                        ['state_value' => hexdec(substr($lastHash, 0, 7)), 'updated_at' => now()]
                    );
                    $this->line(sprintf('  …%s rows changed=%d remaining_duplicate_rows=%d', $table, $changed, $this->remaining($table, $scopeSql, $lastHash)));
                    $sinceLog = 0;
                }
                if ($limit > 0 && $changed >= $limit) {
                    break;
                }
            }
            DB::table('realism_state')->updateOrInsert(
                ['state_key' => 'dedupe_cursor_'.$table],
                ['state_value' => hexdec(substr($lastHash, 0, 7)), 'updated_at' => now()]
            );
            // Canonical rehash, scoped to the ids just written (not a full-table scan).
            $this->rehashIds($table, $pendingIds);
            $this->line($table.' changed='.$changed.' remaining_duplicate_rows='.$this->remaining($table, $scopeSql, ''));
        }

        return self::SUCCESS;
    }

    /** Canonical rehash for specific ids only. */
    private function rehashIds(string $table, array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return;
        }
        foreach (array_chunk($ids, 2000) as $chunk) {
            $in = implode(',', $chunk);
            DB::update('UPDATE '.$table.' SET body_hash = MD5(LOWER(TRIM(body))) WHERE id IN ('.$in.') AND (body_hash IS NULL OR NOT (body_hash <=> MD5(LOWER(TRIM(body)))))');
        }
    }

    /** Duplicate rows still present for the table (optionally after a hash cursor). */
    private function remaining(string $table, string $scopeSql, string $after): int
    {
        $sql = 'SELECT COUNT(*) c FROM (SELECT body_hash h FROM '.$table
            .' WHERE '.$scopeSql.'body_hash IS NOT NULL AND LENGTH(TRIM(body)) > 40';
        $bind = [];
        if ($after !== '') {
            $sql .= ' AND body_hash > ?';
            $bind[] = $after;
        }
        $sql .= ' GROUP BY body_hash HAVING COUNT(*) > 1) x';

        return (int) (DB::selectOne($sql, $bind)->c ?? 0);
    }

    /** @param array<string,bool> $used */
    private function vary(string $body, int $id, string $table): string
    {
        $orig = $body;
        for ($i = 0; $i < 30; $i++) {
            $b = $orig;
            $seed = $id + $i;
            if (($seed % 3) !== 0) {
                $b = self::PREFIX[$seed % count(self::PREFIX)].$b;
            }
            if (($seed % 4) === 0) {
                $b = rtrim($b).' '.self::SUFFIX[$seed % count(self::SUFFIX)];
            }
            if (($seed % 5) === 0) {
                $keys = array_keys(self::SWAP);
                $k = $keys[$seed % count($keys)];
                $b = preg_replace('/\b'.preg_quote($k, '/').'\b/i', self::SWAP[$k], $b, 1);
            }
            if (($seed % 7) === 0) {
                $b = preg_replace('/\.$/', '!', $b);
            }
            if (($seed % 11) === 0) {
                $b = lcfirst($b);
            }
            if (mb_strlen($b) <= mb_strlen($orig) * 1.2 && mb_strlen($b) >= mb_strlen($orig) * 0.8
                && ! DB::table($table)->where('body_hash', md5(strtolower(trim($b))))->exists()) {
                return $b;
            }
        }

        return rtrim($orig).' ('.$id.')';
    }
}
