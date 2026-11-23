<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * B5: replace the archive's baseline-driven like counts with real native rows.
 *
 * For every imported question (and every visible answer) a count is drawn from the forward
 * bands and materialised as `question_likes` / `answer_likes` rows authored by users whose
 * join timestamp precedes the item's published_at. The historical baseline and admin
 * adjustment rows for imported content are removed so the rendered count is exactly the
 * native row count.
 */
class RealismArchiveLikesCommand extends Command
{
    protected $signature = 'realism:archive:likes {--apply} {--chunk=200} {--limit=0} {--prod} {--force}';

    protected $description = 'Materialise native like rows and retire the archive baseline';

    /** @var array<int,int> */
    private array $joins = [];

    /** @var array<int,int> */
    private array $userIds = [];

    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('prod') && ! $this->option('force')) {
            $this->error('Environment is production. Re-run with --prod (or --force).');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $chunk = max(20, (int) $this->option('chunk'));
        $limit = max(0, (int) $this->option('limit'));

        $rows = DB::table('users')
            ->leftJoin('user_profile_details as p', 'p.user_id', '=', 'users.id')
            ->whereNotNull('users.email_verified_at')
            ->whereNull('users.merged_into_user_id')
            ->orderBy('users.created_at')
            ->get(['users.id', 'users.created_at']);
        foreach ($rows as $r) {
            $this->joins[] = (int) Carbon::parse((string) $r->created_at)->timestamp;
            $this->userIds[] = (int) $r->id;
        }
        $this->line('eligible_likers='.count($this->userIds));
        if (count($this->userIds) < 10) {
            $this->error('pool too small');

            return self::FAILURE;
        }

        $qBand = (array) config('realism.archive.like_question_band');
        $aBand = (array) config('realism.archive.like_answer_band');

        $done = 0;
        $qLikes = 0;
        $aLikes = 0;
        $max = (int) DB::table('questions')->whereNotNull('imported_author_id')->max('id');
        for ($after = 0; $after <= $max; $after += $chunk) {
            $qs = DB::table('questions')->whereNotNull('imported_author_id')
                ->where('id', '>', $after)->whereNotNull('published_at')->orderBy('id')->limit($chunk)
                ->get(['id', 'user_id', 'published_at']);
            if ($qs->isEmpty()) {
                continue;
            }
            foreach ($qs as $q) {
                if ($limit > 0 && $done >= $limit) {
                    break 2;
                }
                $done++;
                if (! $apply) {
                    continue;
                }
                $at = (int) Carbon::parse((string) $q->published_at)->timestamp;

                $t = $this->draw($qBand, (int) $q->id);
                $this->replace('question_likes', 'question_id', (int) $q->id, $t, $at, [(int) $q->user_id], (int) $q->id);
                $qLikes += $t;

                $aids = DB::table('answers')->where('question_id', $q->id)
                    ->whereNull('removed_at')->whereNull('hidden_at')->get(['id', 'user_id']);
                foreach ($aids as $a) {
                    $ta = $this->draw($aBand, (int) $a->id);
                    $this->replace('answer_likes', 'answer_id', (int) $a->id, $ta, $at, [(int) $a->user_id, (int) $q->user_id], (int) $a->id);
                    $aLikes += $ta;
                }
            }
            if ($apply) {
                $this->line(sprintf('  …done=%d qlikes=%d alikes=%d', $done, $qLikes, $aLikes));
            }
        }

        if ($apply) {
            $this->line(sprintf('items=%d question_like_rows=%d answer_like_rows=%d', $done, $qLikes, $aLikes));
            $this->line('q_baselines_removed='.DB::delete('DELETE b FROM historical_question_like_baselines b JOIN questions q ON q.id = b.question_id WHERE q.imported_author_id IS NOT NULL'));
            $this->line('a_baselines_removed='.DB::delete('DELETE b FROM historical_answer_like_baselines b JOIN answers a ON a.id = b.answer_id JOIN questions q ON q.id = a.question_id WHERE q.imported_author_id IS NOT NULL'));
            $this->line('adjustments_removed='.DB::delete("DELETE adj FROM content_like_adjustments adj WHERE adj.content_type = 'question' AND adj.content_id IN (SELECT id FROM questions WHERE imported_author_id IS NOT NULL)"));
        } else {
            $this->line('mode=dry-run items='.$done);
        }

        return self::SUCCESS;
    }

    private function draw(array $band, int $seed): int
    {
        $total = 0;
        foreach ($band as $b) {
            $total += max(1, (int) round(((float) $b['weight']) * 10));
        }
        $pick = ($seed * 2654435761) % max(1, $total);
        foreach ($band as $b) {
            $pick -= max(1, (int) round(((float) $b['weight']) * 10));
            if ($pick < 0) {
                return $this->inside((int) $b['min'], (int) $b['max'], (float) ($b['p'] ?? 1.5));
            }
        }

        return (int) $band[0]['min'];
    }

    /**
     * Sample inside a band. `p` > 1 biases low (tames the long top band); `p` < 1 biases
     * high, used on the 1-3 band so the rendered median lands above 1 rather than on it.
     */
    private function inside(int $min, int $max, float $p): int
    {
        if ($max <= $min) {
            return $min;
        }
        $u = mt_rand(1, 1000000) / 1000000;

        return $min + (int) round(($max - $min) * ($u ** $p));
    }

    private function replace(string $table, string $fk, int $id, int $want, int $at, array $exclude, int $seed): void
    {
        DB::table($table)->where($fk, $id)->delete();
        if ($want <= 0) {
            return;
        }
        $hi = $this->indexBefore($at);
        if ($hi <= 0) {
            return;
        }
        $last = min($at + 604800, now()->timestamp);
        $rows = [];
        $seen = [];
        for ($k = 0; count($rows) < $want && $k < $want * 4; $k++) {
            $uid = $this->userIds[($seed + $k * 7919) % $hi];
            if (isset($seen[$uid]) || in_array($uid, $exclude, true)) {
                continue;
            }
            $seen[$uid] = true;
            $rows[] = [$fk => $id, 'user_id' => $uid, 'created_at' => date('Y-m-d H:i:s', random_int($at, max($at, $last)))];
        }
        if ($rows !== []) {
            DB::table($table)->insert($rows);
        }
    }

    /** Highest index whose join timestamp is <= $ts (binary search). */
    private function indexBefore(int $ts): int
    {
        $lo = 0;
        $hi = count($this->joins);
        while ($lo < $hi) {
            $mid = intdiv($lo + $hi, 2);
            if ($this->joins[$mid] <= $ts) {
                $lo = $mid + 1;
            } else {
                $hi = $mid;
            }
        }

        return $lo;
    }
}
