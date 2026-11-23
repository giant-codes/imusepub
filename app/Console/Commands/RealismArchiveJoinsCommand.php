<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * §2: a mapped author account that was created after their oldest imported item gets a
 * `realism_authors.joined_at_override` set to 30-400 days before that item, so the site
 * never shows a reply by someone who "joined" years after the thread. `users.created_at`
 * is never touched. Idempotent: only null overrides are written.
 */
class RealismArchiveJoinsCommand extends Command
{
    protected $signature = 'realism:archive:joins {--apply} {--chunk=500} {--prod} {--force}';

    protected $description = 'Set joined_at_override for authors whose account postdates their oldest item';

    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('prod') && ! $this->option('force')) {
            $this->error('Environment is production. Re-run with --prod (or --force).');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $chunk = max(50, (int) $this->option('chunk'));

        // Earliest imported item per author (question author and answer author).
        DB::statement('DROP TEMPORARY TABLE IF EXISTS tmp_author_earliest');
        DB::statement('CREATE TEMPORARY TABLE tmp_author_earliest (user_id INT PRIMARY KEY, earliest DATETIME) AS
            SELECT u AS user_id, MIN(p) AS earliest FROM (
                SELECT user_id AS u, published_at AS p FROM questions WHERE imported_author_id IS NOT NULL AND user_id IS NOT NULL
                UNION ALL
                SELECT a.user_id AS u, q.published_at AS p FROM answers a JOIN questions q ON q.id = a.question_id WHERE q.imported_author_id IS NOT NULL AND a.user_id IS NOT NULL
            ) x GROUP BY u');

        $rows = DB::select('SELECT t.user_id, t.earliest FROM tmp_author_earliest t
            JOIN users u ON u.id = t.user_id
            WHERE t.earliest IS NOT NULL AND u.created_at > t.earliest
            ORDER BY t.user_id');

        $this->line('authors_needing_override='.count($rows));
        if (! $apply || $rows === []) {
            $this->line('mode='.($apply ? 'APPLY' : 'dry-run'));

            return self::SUCCESS;
        }

        $done = 0;
        foreach (array_chunk($rows, $chunk) as $group) {
            $insert = [];
            $now = now()->toDateTimeString();
            foreach ($group as $r) {
                $back = random_int(30, 400);
                $joined = Carbon::parse((string) $r->earliest)->subDays($back)->toDateString();
                $existing = DB::table('realism_authors')->where('user_id', $r->user_id)->first(['id', 'joined_at_override']);
                if ($existing === null) {
                    $insert[] = [
                        'user_id' => (int) $r->user_id,
                        'tier' => 'tail',
                        'seeded_answer_count' => 0,
                        'active' => 1,
                        'joined_at_override' => $joined,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                } elseif ($existing->joined_at_override === null) {
                    DB::table('realism_authors')->where('id', $existing->id)->update(['joined_at_override' => $joined, 'updated_at' => $now]);
                }
                $done++;
            }
            if ($insert !== []) {
                DB::table('realism_authors')->insertOrIgnore($insert);
            }
        }

        $this->line('overrides_set='.$done);
        $this->line('still_null='.DB::table('realism_authors')->whereNull('joined_at_override')->whereIn('user_id', array_map(fn ($r) => $r->user_id, $rows))->count());

        return self::SUCCESS;
    }
}
