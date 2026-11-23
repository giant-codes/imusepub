<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Restores rows from an archive run's snapshots. Idempotent: re-running restores the same
 * values. Clears removed_at as part of the restore.
 */
class RealismArchiveRollbackCommand extends Command
{
    protected $signature = 'realism:archive:rollback {--run= : Run id to roll back} {--chunk=500}';

    protected $description = 'Restore imported rows from archive_realism_snapshots for a run';

    public function handle(): int
    {
        $run = (string) $this->option('run');
        if ($run === '') {
            $this->error('Pass --run=<id> (see archive_realism_snapshots.run_id).');

            return self::FAILURE;
        }

        $total = 0;
        foreach (['comment', 'answer', 'question'] as $type) {
            $table = match ($type) {
                'comment' => 'answer_comments',
                'answer' => 'answers',
                default => 'questions',
            };
            $flagsOnly = $table !== 'questions';
            $max = (int) DB::table('archive_realism_snapshots')
                ->where('run_id', $run)->where('entity_type', $type)->max('id');

            for ($after = 0; $after < $max; ) {
                $rows = DB::table('archive_realism_snapshots')
                    ->where('run_id', $run)->where('entity_type', $type)
                    ->where('id', '>', $after)->orderBy('id')->limit((int) $this->option('chunk'))->get();
                if ($rows->isEmpty()) {
                    break;
                }

                // Slim snapshots (b3/b3b) only undo the flags, so one UPDATE per chunk.
                $allSlim = $rows->every(fn ($s) => count((array) json_decode((string) $s->row_snapshot, true)) === 1);
                if ($allSlim && $flagsOnly) {
                    $after = (int) $rows->last()->id;
                    $ids = $rows->pluck('entity_id')->map(fn ($v) => (int) $v)->all();
                    foreach (array_chunk($ids, 2000) as $batch) {
                        DB::table($table)->whereIn('id', $batch)->update(['removed_at' => null, 'hidden_at' => null]);
                    }
                    $total += count($ids);

                    continue;
                }

                foreach ($rows as $snap) {
                    $after = (int) $snap->id;
                    $values = (array) json_decode((string) $snap->row_snapshot, true, flags: JSON_THROW_ON_ERROR);
                    unset($values['id']);
                    if (in_array($table, ['answers', 'answer_comments'], true)) {
                        $values['removed_at'] = null;
                    }
                    DB::table($table)->where('id', (int) $snap->entity_id)->update($values);
                    $total++;
                }
            }
            $this->line("restored {$type} rows for run {$run}");
        }

        $this->info("Rollback complete: {$total} row(s) restored (run {$run}).");

        return self::SUCCESS;
    }
}
