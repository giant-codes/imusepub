<?php

namespace App\Console\Commands;

use App\DiscussionImport\ImportFormatException;
use App\DiscussionImport\ImportProfile;
use App\DiscussionImport\LocalDiscussionImport;
use App\DiscussionImport\PrivateStructuralScan;
use Illuminate\Console\Command;
use Throwable;

final class ImportDiscussions extends Command
{
    protected $signature = 'discussions:import
        {--source= : Exact Desktop Quesvi source directory}
        {--profile= : Approved deterministic format profile JSON}
        {--state= : Private Local AppData state directory}
        {--dry-run : Perform a content-blind structural dry run}
        {--commit : Import source-validated historical units after protected backup, restore and target-engine gates pass}';

    protected $description = 'Content-blind, local-only historical discussion import';

    public function handle(LocalDiscussionImport $commitImport, PrivateStructuralScan $scan): int
    {
        ini_set('display_errors', '0');
        ini_set('log_errors', '0');
        set_error_handler(static function (): never {
            throw new ImportFormatException('E_RUNTIME_WARNING');
        });
        try {
            if ((bool) $this->option('commit') && (bool) $this->option('dry-run')) {
                return $this->safeFailure('E_MODE_CONFLICT');
            }
            $source = (string) $this->option('source');
            $profilePath = (string) $this->option('profile');
            $state = (string) $this->option('state');
            if ($source === '' || $profilePath === '' || $state === '') {
                return $this->safeFailure('E_ARGUMENT_REQUIRED');
            }
            $profileJson = @file_get_contents($profilePath);
            if (! is_string($profileJson)) {
                return $this->safeFailure('E_PROFILE_READ');
            }
            $profile = ImportProfile::fromJson($profileJson);
            if ((bool) $this->option('commit')) {
                $result = $commitImport->commit($source, $state, $profile);
            } else {
                // This path performs only local parsing and encrypted staging; it does not call DB.
                $result = $scan->run($source, $state, 0, $profile->hash);
            }
            $this->line(json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (ImportFormatException $failure) {
            return $this->safeFailure($failure->safeCode);
        } catch (Throwable) {
            return $this->safeFailure('E_IMPORT_FAILED');
        } finally {
            restore_error_handler();
        }
    }

    private function safeFailure(string $code): int
    {
        $this->line((string) json_encode(['status' => 'failed', 'code' => $code], JSON_UNESCAPED_SLASHES));

        return self::FAILURE;
    }
}
