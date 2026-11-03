<?php

namespace Tests\Unit;

use App\DiscussionImport\PrivateStructuralScan;
use App\DiscussionImport\SafeScanReport;
use PHPUnit\Framework\TestCase;

final class PrivateStructuralScanTest extends TestCase
{
    private function paths(): array
    {
        $base = getenv('LOCALAPPDATA').'/QuesviImportPrivate/synthetic-tests/'.bin2hex(random_bytes(8));
        mkdir($base.'/source', 0700, true);

        return [$base.'/source', $base.'/state'];
    }

    public function test_interruption_resume_and_repeat_preserve_distinct_sources_and_never_commit(): void
    {
        [$source, $state] = $this->paths();
        $text = file_get_contents(__DIR__.'/../Fixtures/discussion-provisional.synthetic.txt');
        file_put_contents($source.'/first.txt', $text);
        file_put_contents($source.'/second.txt', $text);
        $scanner = new PrivateStructuralScan();
        $interrupted = $scanner->run($source, $state, 1);
        self::assertSame('interrupted_checkpoint', $interrupted['status']);
        $resumed = $scanner->run($source, $state);
        self::assertSame(2, $resumed['counts']['files_processed']);
        self::assertSame(1, $resumed['counts']['files_reused']);
        self::assertSame(4, $resumed['counts']['question_candidates']);
        self::assertSame(8, $resumed['counts']['answer_candidates']);
        self::assertSame(16, $resumed['counts']['reply_candidates']);
        self::assertSame(2, $resumed['counts']['repeated_question_ids']);
        self::assertSame(0, $resumed['counts']['source_moves']);
        $repeated = $scanner->run($source, $state);
        self::assertSame(2, $repeated['counts']['files_reused']);
        self::assertSame(0, $repeated['counts']['committed_units']);
        self::assertSame(0, $repeated['counts']['question_units_commit_validated']);
        self::assertSame(hash('sha256', $text), hash_file('sha256', $source.'/first.txt'));
    }

    public function test_changed_sources_remain_conflicts_on_repeated_scans_and_moves_are_held(): void
    {
        [$source, $state] = $this->paths();
        $fixture = file_get_contents(__DIR__.'/../Fixtures/discussion-provisional.synthetic.txt');
        file_put_contents($source.'/fixture.txt', $fixture);
        $scanner = new PrivateStructuralScan();
        $scanner->run($source, $state);
        file_put_contents($source.'/fixture.txt', $fixture."\n");
        self::assertSame(1, $scanner->run($source, $state)['counts']['source_changes']);
        self::assertSame(1, $scanner->run($source, $state)['counts']['source_changes']);
        self::assertTrue(copy($source.'/fixture.txt', $source.'/moved.txt'));
        self::assertTrue(unlink($source.'/fixture.txt'));
        file_put_contents($source.'/moved.txt', $fixture);
        $report = $scanner->run($source, $state);
        self::assertSame(1, $report['counts']['source_moves']);
        self::assertSame(1, $report['counts']['source_removed']);
    }

    public function test_outputs_and_encrypted_staging_do_not_expose_synthetic_canaries(): void
    {
        [$source, $state] = $this->paths();
        $canary = 'FABRICATED_PRIVATE_CANARY_'.bin2hex(random_bytes(8));
        $fixture = str_replace('First fabricated answer.', $canary, file_get_contents(__DIR__.'/../Fixtures/discussion-provisional.synthetic.txt'));
        file_put_contents($source.'/'.$canary.'.txt', $fixture);
        ob_start();
        try {
            $report = (new PrivateStructuralScan())->run($source, $state);
        } finally {
            $printed = ob_get_clean();
        }
        self::assertSame('', $printed);
        self::assertStringNotContainsString($canary, json_encode($report));
        foreach (glob($state.'/*') as $artifact) {
            self::assertStringNotContainsString($canary, file_get_contents($artifact));
        }
        $runner = dirname(__DIR__, 2).'/tools/discussion-import-safe-scan.php';
        $process = proc_open([PHP_BINARY, $runner, $source.'/'.$canary.'/missing', $state], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(1, proc_close($process));
        self::assertStringNotContainsString($canary, $output.$error);
        self::assertSame('', $error);
        self::assertSame(['status' => 'failed', 'code' => 'E_SOURCE_ROOT'], json_decode($output, true));
        $process = proc_open([PHP_BINARY, $runner, $source, $state], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process));
        self::assertSame('', $error);
        self::assertStringNotContainsString($canary, $output);
        self::assertSame('dry_run_complete_held', json_decode($output, true)['status']);
    }

    public function test_closed_vocabulary_serializer_rejects_synthetic_canaries_in_output_fields(): void
    {
        $canary = 'FABRICATED_OUTPUT_CANARY_'.bin2hex(random_bytes(8));
        $report = [
            'status' => 'dry_run_complete_held',
            'counts' => ['files_discovered' => 0],
            'issue_code_counts' => [],
            'source_integrity_verified' => true,
        ];
        $report['counts'][$canary] = 1;
        try {
            SafeScanReport::encode($report);
            self::fail('Unknown count keys must be rejected before serialization.');
        } catch (\App\DiscussionImport\ImportFormatException $failure) {
            self::assertSame('E_SAFE_REPORT_COUNT', $failure->safeCode);
        }
        $report['counts'] = ['files_discovered' => 0];
        $report['issue_code_counts'] = [$canary => 1];
        try {
            SafeScanReport::encode($report);
            self::fail('Unknown issue keys must be rejected before serialization.');
        } catch (\App\DiscussionImport\ImportFormatException $failure) {
            self::assertSame('E_SAFE_REPORT_ISSUES', $failure->safeCode);
        }
    }
}
