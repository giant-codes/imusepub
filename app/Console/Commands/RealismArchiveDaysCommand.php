<?php

namespace App\Console\Commands;

use App\Support\RankScore;
use App\Support\Realism\DiurnalClock;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * B2b: spread over-loaded publication days backwards across the quiet months so no day
 * exceeds the cap. Relative order is preserved (moves are assigned to slots in
 * chronological order) and every child is shifted by the same delta as its parent, so
 * children stay after their parent and no negative gap can appear.
 */
class RealismArchiveDaysCommand extends Command
{
    protected $signature = 'realism:archive:days
        {--apply} {--from=2026-08-01} {--to=2026-10-31} {--cap=60} {--prod} {--force}';

    protected $description = 'Rebalance question volume across days into a 20-60 band';

    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('prod') && ! $this->option('force')) {
            $this->error('Environment is production. Re-run with --prod (or --force).');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $cap = max(1, (int) $this->option('cap'));
        $from = Carbon::parse((string) $this->option('from'))->startOfDay();
        $to = Carbon::parse((string) $this->option('to'))->startOfDay();

        $shares = DB::select('SELECT DATE(published_at) d, COUNT(*) c FROM questions
            WHERE imported_author_id IS NOT NULL AND published_at IS NOT NULL GROUP BY d ORDER BY d');
        $counts = [];
        foreach ($shares as $s) {
            $counts[(string) $s->d] = (int) $s->c;
        }

        // Moves: the overflow above the cap, oldest first within each day.
        $moves = [];
        foreach ($counts as $day => $n) {
            if ($n <= $cap) {
                continue;
            }
            $ids = DB::table('questions')->where('imported_author_id', '!=', null)
                ->whereDate('published_at', $day)->orderBy('published_at')->orderBy('id')
                ->pluck('id')->all();
            $moves = array_merge($moves, array_slice($ids, $cap));
        }

        $this->line(sprintf('days_over_cap=%d moves=%d cap=%d window=%s..%s',
            count(array_filter($counts, fn ($n) => $n > $cap)), count($moves), $cap, $from->toDateString(), $to->toDateString()));

        if ($moves === []) {
            $this->info('no day exceeds the cap');

            return self::SUCCESS;
        }

        // Free slots, spread evenly across the window so the whole window is used.
        $dayList = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $dayList[] = $d->toDateString();
        }
        $days = max(1, count($dayList));
        $perDay = intdiv(count($moves), $days);
        $extra = count($moves) % $days;
        $slots = [];
        foreach ($dayList as $i => $day) {
            $have = $counts[$day] ?? 0;
            $want = min($cap - $have, $perDay + ($i < $extra ? 1 : 0));
            for ($k = 0; $k < max(0, $want); $k++) {
                $slots[] = $day;
            }
        }
        $this->line(sprintf('free_slots=%d per_day=%d', count($slots), $perDay));

        if ($slots === []) {
            $this->error('no free slots in window');

            return self::FAILURE;
        }

        $plan = [];
        foreach ($moves as $i => $qid) {
            if (! isset($slots[$i])) {
                break;
            }
            $plan[$qid] = $slots[$i];
        }
        $this->line('planned='.count($plan).' (unplaced='.(count($moves) - count($plan)).')');

        if (! $apply) {
            $first = array_key_first($plan);
            $this->line('sample: q'.$first.' -> '.$plan[$first]);
            $this->line('mode=dry-run');

            return self::SUCCESS;
        }

        $touched = [];
        $done = 0;
        foreach ($plan as $qid => $day) {
            $q = DB::table('questions')->where('id', $qid)->first(['id', 'published_at']);
            if ($q === null) {
                continue;
            }
            $anchor = Carbon::parse($day.' 06:00:00');
            $ast = $anchor->addHours($this->weightedHour(6, 23))->addMinutes(random_int(0, 59));
            $old = Carbon::parse((string) $q->published_at);
            $delta = $ast->timestamp - $old->timestamp;

            DB::table('questions')->where('id', $qid)->update([
                'published_at' => $ast->toDateTimeString(),
                'created_at' => $ast->toDateTimeString(),
                'updated_at' => $ast->toDateTimeString(),
            ]);
            DB::statement('UPDATE answers SET created_at = DATE_ADD(created_at, INTERVAL ? SECOND) WHERE question_id = ?', [$delta, $qid]);
            DB::statement('UPDATE answer_comments c JOIN answers a ON a.id = c.answer_id SET c.created_at = DATE_ADD(c.created_at, INTERVAL ? SECOND) WHERE a.question_id = ?', [$delta, $qid]);
            $touched[] = (int) $qid;
            $done++;
            if ($done % 200 === 0) {
                $this->line('  …'.$done);
            }
        }

        RankScore::recomputeMany($touched);
        $this->line('moved='.$done);

        $after = DB::select('SELECT DATE(published_at) d, COUNT(*) c FROM questions
            WHERE imported_author_id IS NOT NULL AND published_at IS NOT NULL GROUP BY d ORDER BY c DESC LIMIT 8');
        foreach ($after as $a) {
            $this->line('  '.$a->d.' = '.$a->c);
        }

        return self::SUCCESS;
    }

    private function weightedHour(int $lo, int $hi): int
    {
        $total = 0;
        for ($h = $lo; $h <= $hi; $h++) {
            $total += DiurnalClock::hourWeight($h);
        }
        $pick = random_int(1, max(1, $total));
        for ($h = $lo; $h <= $hi; $h++) {
            $pick -= DiurnalClock::hourWeight($h);
            if ($pick <= 0) {
                return $h;
            }
        }

        return $hi;
    }
}
