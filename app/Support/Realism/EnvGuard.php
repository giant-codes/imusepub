<?php

namespace App\Support\Realism;

use Illuminate\Console\Command;

/**
 * One convention for the whole realism namespace.
 *
 * Every realism command ACCEPTS `--prod` (and `--force`) so call sites are uniform, and the guard
 * only actually blocks. It never blocks under the test runner: `config:cache` bakes APP_ENV, so a
 * local box with a cached prod config reports `production` from inside a test and would otherwise
 * demand a flag as well. Read-only commands may call `blocked(..., mutating: false)` and ignore it.
 */
final class EnvGuard
{
    public static function blocked(Command $command, bool $mutating = true): bool
    {
        if (! $mutating || self::underTestRunner()) {
            return false;
        }

        if ($command->option('prod') || $command->option('force')) {
            return false;
        }

        return app()->environment('production');
    }

    /**
     * app()->runningUnitTests() is itself config-based, so a cached prod config makes it false
     * inside a test. PHPUnit's own constant is independent of the config cache.
     */
    private static function underTestRunner(): bool
    {
        return defined('PHPUNIT_COMPOSER_INSTALL') || app()->runningUnitTests();
    }

    public static function refuse(Command $command): int
    {
        $command->error('Environment is production. Re-run with --prod (or --force).');

        return Command::FAILURE;
    }
}
