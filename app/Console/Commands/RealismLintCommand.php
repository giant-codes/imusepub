<?php

namespace App\Console\Commands;

use App\Services\Realism\RealismLint;
use Illuminate\Console\Command;

class RealismLintCommand extends Command
{
    protected $signature = 'realism:lint {--batch= : Comma-separated published question ids}';

    protected $description = 'Lint a published batch against the realism rules';

    public function handle(RealismLint $lint): int
    {
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $this->option('batch')))));
        if ($ids === []) {
            $this->error('Pass --batch=<id,id,...> with published question ids.');

            return self::FAILURE;
        }

        $result = $lint->lintBatch($ids);
        foreach ($result['checks'] as $name => $check) {
            $tag = $check['skipped'] ? '<comment>SKIP</comment>' : ($check['ok'] ? '<info>PASS</info>' : '<error>FAIL</error>');
            $this->line(sprintf('%s %-28s %s', $tag, $name, $check['detail']));
        }

        if (! $result['ok']) {
            $this->newLine();
            $this->error('Lint failed: '.implode(', ', $result['failed']));

            return self::FAILURE;
        }

        $this->info('Lint passed.');

        return self::SUCCESS;
    }
}
