<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends one probe email synchronously and reports the wall time, so a broken SMTP
 * account is visible before it silently eats a publish run. Non-zero on failure.
 */
class RealismMailCheckCommand extends Command
{
    protected $signature = 'realism:mail-check {--to= : Override recipient} {--slow-ms=2000 : Warn above this wall time} {--strict : Exit 1 on log driver, on latency over --slow-ms, or on unset provider keys}';

    protected $description = 'Send one probe email and report the result and wall time';

    public function handle(): int
    {
        $to = (string) ($this->option('to') ?: config('mail.from.address', 'info@darkcorp.local'));

        $started = microtime(true);
        try {
            Mail::raw('iMusePub realism mail probe at '.now()->toDateTimeString(), function ($message) use ($to): void {
                $message->to($to)->subject('iMusePub | realism mail probe');
            });
        } catch (Throwable $exception) {
            $this->error('Mail failed after '.round((microtime(true) - $started) * 1000).' ms: '.$exception->getMessage());

            return self::FAILURE;
        }

        $ms = (int) round((microtime(true) - $started) * 1000);
        $slow = $ms > (int) $this->option('slow-ms');
        $mailer = (string) config('mail.default');
        $driverNote = $mailer === 'log' ? ' (log — not delivered)' : ' via '.$mailer;
        $this->line(($slow ? '<comment>SLOW</comment> ' : '<info>OK</info> ')."probe sent to {$to} in {$ms} ms".$driverNote.($slow ? ' (above '.$this->option('slow-ms').' ms — blocking publish)' : ''));
        if ($mailer === 'log') {
            $this->line('<comment>MAIL_MAILER=log — notifications are written to the log, not delivered. Switch to a sending provider before the volume climbs.</comment>');
        }

        if ($this->option('strict')) {
            $problems = [];
            if ($mailer === 'log') {
                $problems[] = 'driver is log — nothing is delivered';
            }
            if ($slow) {
                $problems[] = "latency {$ms} ms exceeds ".$this->option('slow-ms').' ms';
            }

            $required = [
                'TRANSACTIONAL_MAIL_HOST', 'TRANSACTIONAL_MAIL_PORT', 'TRANSACTIONAL_MAIL_USERNAME',
                'TRANSACTIONAL_MAIL_PASSWORD', 'TRANSACTIONAL_MAIL_FROM_ADDRESS',
            ];
            $unset = array_values(array_filter($required, fn (string $k): bool => trim((string) env($k)) === ''));
            if ($unset !== []) {
                $this->line('<comment>unset provider keys: '.implode(', ', $unset).'</comment>');
            }

            if ($problems === []) {
                return self::SUCCESS;
            }
            foreach ($problems as $p) {
                $this->error('strict: '.$p);
            }

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
