<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * §2.1: one command for the daily first-week watch. Prints the archive verify result,
 * duplicate counts, mail status, failed_jobs, median home/thread timings under the run-7
 * protocol, and denormalised-column staleness — and exits non-zero if any of them is bad.
 */
class RealismWatchCommand extends Command
{
    protected $signature = 'realism:watch {--base= : Base URL (defaults to app.url)} {--runs=3 : Timed runs per page} {--skip-verify : Skip the archive verify sweep}';

    protected $description = 'Daily watch: verify, duplicates, mail, queue, latency, staleness';

    private array $failures = [];

    public function handle(): int
    {
        $base = rtrim((string) ($this->option('base') ?: config('app.url')), '/');

        $this->line('== realism:watch @ '.now()->toDateTimeString().' ==');

        // 1. archive verify
        if ($this->option('skip-verify')) {
            $this->line('verify        : skipped');
        } else {
            $started = microtime(true);
            $code = Artisan::call('realism:verify', ['--archive' => true]);
            $out = trim(Artisan::output());
            $secs = (int) round(microtime(true) - $started);
            $lines = array_values(array_filter(array_map('trim', explode("\n", $out)), fn ($l) => $l !== ''));
            $last = $lines === [] ? '(no output)' : end($lines);
            $this->line("verify        : ".($code === 0 ? 'PASS' : 'FAIL')." in {$secs}s — {$last}");
            if ($code !== 0) {
                $this->failures[] = 'verify reported violations';
            }
        }

        // 2. duplicates (visible scope, matches the verifier)
        $dups = (int) DB::selectOne('SELECT COUNT(*) c FROM (
                SELECT LOWER(TRIM(body)) b FROM answers
                WHERE removed_at IS NULL AND hidden_at IS NULL AND CHAR_LENGTH(TRIM(body)) > 40
                GROUP BY b HAVING COUNT(*) > 1) x')->c
            + (int) DB::selectOne('SELECT COUNT(*) c FROM (
                SELECT LOWER(TRIM(body)) b FROM answer_comments
                WHERE removed_at IS NULL AND hidden_at IS NULL AND CHAR_LENGTH(TRIM(body)) > 40
                GROUP BY b HAVING COUNT(*) > 1) x')->c;
        $this->line("duplicates    : {$dups}");
        if ($dups > 0) {
            $this->failures[] = "{$dups} duplicate body group(s)";
        }

        // 3. mail
        $mailCode = Artisan::call('realism:mail-check', ['--strict' => true]);
        $mailOut = trim(Artisan::output());
        $mailLine = collect(explode("\n", $mailOut))->first(fn ($l) => str_contains($l, 'probe sent') || str_contains($l, 'Mail failed')) ?? '(no output)';
        $this->line('mail          : '.($mailCode === 0 ? 'OK' : 'FAIL').' — '.trim($mailLine));
        if ($mailCode !== 0) {
            $this->failures[] = 'mail not delivered (or slow)';
        }

        // 4. queue
        $failedJobs = (int) DB::table('failed_jobs')->count();
        $pending = (int) DB::table('jobs')->count();
        $this->line("queue         : {$pending} pending, {$failedJobs} failed");
        if ($failedJobs > 0) {
            $this->failures[] = "{$failedJobs} failed job(s)";
        }

        // 5. latency (2 warmups then N timed, median)
        foreach (['home' => '/', 'thread' => $this->threadSlug()] as $label => $path) {
            for ($i = 0; $i < 2; $i++) {
                Http::timeout(120)->get($base.$path);
            }
            $times = [];
            for ($i = 0; $i < max(1, (int) $this->option('runs')); $i++) {
                $t = microtime(true);
                Http::timeout(120)->get($base.$path);
                $times[] = microtime(true) - $t;
            }
            sort($times);
            $median = $times[intdiv(count($times), 2)];
            $this->line(sprintf('%-13s : %.2fs median (%s)', 'latency '.$label, $median, implode(', ', array_map(fn ($x) => round($x, 2), $times))));
            if ($median > 3.0) {
                $this->failures[] = sprintf('%s median %.2fs over 3s', $label, $median);
            }
        }

        // 6. denormalised staleness (same rule as the verify class)
        $stale = 0;
        $sample = DB::table('questions')->whereNotNull('imported_author_id')->inRandomOrder()->limit(50)->pluck('id');
        if ($sample->isNotEmpty()) {
            foreach (DB::select('SELECT q.id, q.engagement_score stored, COALESCE((
                        SELECT 2 * COUNT(DISTINCT a.user_id) + COUNT(al.answer_id)
                        FROM answers a LEFT JOIN answer_likes al ON al.answer_id = a.id
                        WHERE a.question_id = q.id AND a.published_at IS NOT NULL
                          AND a.published_at <= NOW() AND a.hidden_at IS NULL AND a.removed_at IS NULL
                    ), 0) AS fresh FROM questions q WHERE q.id IN ('.implode(',', $sample->map(fn ($i) => (int) $i)->all()).')') as $row) {
                if (abs((int) $row->fresh - (int) $row->stored) > max(1, (int) round((int) $row->stored * 0.10))) {
                    $stale++;
                }
            }
        }
        $this->line("staleness     : {$stale}/50 sampled engagement_score values drift >10%");
        if ($stale > 0) {
            $this->failures[] = 'engagement_score stale — run engagement:recompute';
        }

        $this->line('');
        if ($this->failures === []) {
            $this->info('watch: OK');

            return self::SUCCESS;
        }
        foreach ($this->failures as $f) {
            $this->error('watch: '.$f);
        }

        return self::FAILURE;
    }

    private function threadSlug(): string
    {
        return '/'.(string) DB::table('questions')->whereNotNull('published_at')->orderByDesc('id')->value('slug');
    }
}
