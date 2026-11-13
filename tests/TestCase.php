<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Process;
use PDO;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    // The migrations are MySQL-flavoured (raw DDL, SET FOREIGN_KEY_CHECKS, ALTER ... MODIFY),
    // so the suite runs against a dedicated empty MySQL schema instead of sqlite :memory:.
    // Each test is wrapped in a transaction, so count assertions hold.
    use RefreshDatabase;

    /**
     * MariaDB 10.4 (the XAMPP build) misreports table existence right after a bulk
     * `db:wipe`, so `migrate:fresh` leaves a half-built schema ("table does not exist" for
     * a table it just created). Rebuilding through the mysql client in one session and
     * applying the migrations on top is deterministic.
     * A scratch reproduction on MariaDB 10.4.32 with both an empty schema and the 20-table
     * fixture passed; keep this workaround until the original failure is reproducible with
     * the same connection setup.
     */
    protected function refreshTestDatabase(): void
    {
        if (! RefreshDatabaseState::$migrated) {
            $this->rebuildTestSchema();
            $this->app->make(Kernel::class)->setArtisan(null);
            RefreshDatabaseState::$migrated = true;
        }

        $this->beginDatabaseTransaction();
    }

    private function rebuildTestSchema(): void
    {
        $host = (string) config('database.connections.mysql.host');
        $port = (string) config('database.connections.mysql.port');
        $user = (string) config('database.connections.mysql.username');
        $password = (string) config('database.connections.mysql.password');
        $database = (string) config('database.connections.mysql.database');

        $client = is_file('C:\\xampp\\mysql\\bin\\mysql.exe') ? 'C:\\xampp\\mysql\\bin\\mysql.exe' : 'mysql';
        $auth = ['-h', $host, '-P', $port, '-u', $user, '-p'.$password];

        // Drop and create over one PDO handle: the CLI round-trips race with the server's
        // schema bookkeeping, and a lost database here fails the whole run.
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $host, $port),
            $user,
            $password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        $pdo->exec("drop database if exists `{$database}`");
        $pdo->exec("create database `{$database}`");
        $pdo = null;

        $schema = (string) file_get_contents(database_path('schema/quesvi.sql'));
        $this->runProcess(mysqlArgs($client, $auth, [$database]), "SET FOREIGN_KEY_CHECKS=0;\n".$schema."\nSET FOREIGN_KEY_CHECKS=1;\n");

        $this->runProcess([PHP_BINARY, 'artisan', 'migrate', '--force', '--no-interaction'], '', base_path());
    }

    /**
     * @param  list<string>  $command
     */
    private function runProcess(array $command, ?string $input, ?string $cwd = null): void
    {
        $process = Process::path($cwd ?? base_path())->timeout(300);
        if ($input !== null) {
            $process = $process->input($input);
        }

        $result = $process->run($command);
        if ($result->failed()) {
            throw new RuntimeException(
                'Test schema rebuild failed: '.implode(' ', $command).' :: '.trim($result->errorOutput().' '.$result->output())
            );
        }
    }
}

/**
 * @param  list<string>  $auth
 * @param  list<string>  $args
 * @return list<string>
 */
function mysqlArgs(string $binary, array $auth, array $args): array
{
    return array_values(array_merge([$binary], $auth, $args));
}
