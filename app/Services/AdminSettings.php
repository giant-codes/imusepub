<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;

class AdminSettings
{
    /**
     * Site-wide mail identity defaults.
     *
     * The administrator can override these values from Admin -> Settings -> Email
     * when transport settings are managed in the database.
     */
    public const MAIL_DEFAULTS = [
        'sender_name' => 'iMusePub',
        'sender_email' => 'info@darkquora.com',
        'reply_to_email' => 'info@darkquora.com',
        'smtp_host' => 'smtp.hostinger.com',
        'smtp_port' => '587',
        'smtp_username' => 'info@darkquora.com',
        'smtp_password' => '',
        'smtp_encryption' => 'tls',
        'smtp_timeout' => '30',
    ];

    public function get(string $key, mixed $default = null): mixed
    {
        if (! Schema::hasTable('quesvi_admin_settings')) {
            return $default;
        }
        $row = DB::table('quesvi_admin_settings')->where('setting_key', $key)->first();
        if (! $row) {
            return $default;
        }
        if ($row->encrypted) {
            try {
                return Crypt::decryptString($row->setting_value ?? '');
            } catch (\Throwable) {
                return null;
            }
        }

        return $row->setting_value;
    }

    public function set(string $key, ?string $value, bool $encrypted = false): void
    {
        $stored = $value;
        if ($encrypted && $value !== null && $value !== '') {
            $stored = Crypt::encryptString($value);
        }
        DB::table('quesvi_admin_settings')->updateOrInsert(['setting_key' => $key], ['setting_value' => $stored, 'encrypted' => $encrypted, 'updated_at' => now()]);
    }

    public function enabled(string $key, bool $default = false): bool
    {
        return filter_var($this->get($key, $default ? '1' : '0'), FILTER_VALIDATE_BOOLEAN);
    }

    /** Browser content deterrents are enabled until an administrator disables them. */
    public function contentProtectionEnabled(): bool
    {
        return $this->enabled('content_protection_enabled', true);
    }

    public function publicIndexingAllowed(): bool
    {
        if (! $this->enabled('public_indexing', (bool) config('quesvi.indexing'))) {
            return false;
        }
        // Useful in development and on staging: index even when the host looks local.
        if ($this->enabled('force_public_indexing', false)) {
            return true;
        }
        $host = strtolower((string) (parse_url(config('app.url'), PHP_URL_HOST) ?: request()->getHost()));
        if ($host === 'localhost' || $host === '127.0.0.1' || $host === '::1' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.test')) {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $ip = ip2long($host);
            $privateRanges = [[ip2long('10.0.0.0'), 8], [ip2long('172.16.0.0'), 12], [ip2long('192.168.0.0'), 16], [ip2long('127.0.0.0'), 8]];
            foreach ($privateRanges as [$network, $bits]) {
                $mask = -1 << (32 - $bits);
                if (($ip & $mask) === ($network & $mask)) {
                    return false;
                }
            }
        }

        return true;
    }

    public function mailSettingsFromEnvironment(): bool
    {
        return (bool) config('mail.use_env_settings');
    }

    /** Every mail key resolved to the effective sender and transport settings. */
    public function mailValues(): array
    {
        $smtp = config('mail.mailers.smtp');
        if ($this->mailSettingsFromEnvironment()) {
            return [
                'sender_name' => (string) config('mail.from.name'),
                'sender_email' => (string) config('mail.from.address'),
                'reply_to_email' => (string) config('mail.reply_to'),
                'smtp_host' => (string) $smtp['host'],
                'smtp_port' => (string) $smtp['port'],
                'smtp_username' => (string) $smtp['username'],
                'smtp_password' => (string) $smtp['password'],
                'smtp_encryption' => ($smtp['scheme'] ?? null) === 'smtps' ? 'ssl' : 'tls',
                'smtp_timeout' => (string) ($smtp['timeout'] ?? self::MAIL_DEFAULTS['smtp_timeout']),
            ];
        }

        $defaults = self::MAIL_DEFAULTS;
        $defaults['smtp_password'] = (string) $smtp['password'];
        $values = [];
        foreach ($defaults as $key => $default) {
            $stored = $this->get($key);
            $values[$key] = ($stored === null || $stored === '') ? $default : (string) $stored;
        }
        $values['sender_name'] = (string) preg_replace('/Dark[ -]?Quora|Quesvi/i', 'iMusePub', $values['sender_name']);

        return $values;
    }

    public function applyMailConfig(?array $mail = null): void
    {
        if ($this->mailSettingsFromEnvironment()) {
            return;
        }

        $mail ??= $this->mailValues();
        if (! $mail['smtp_host']) {
            return;
        }
        // Laravel 12 drives SMTP security through the DSN scheme, so map the
        // admin's encryption choice onto the scheme and auto-TLS flag.
        $encryption = strtolower($mail['smtp_encryption'] ?: 'tls');
        Config::set([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.transport' => 'smtp',
            'mail.mailers.smtp.scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'mail.mailers.smtp.auto_tls' => $encryption !== 'none',
            'mail.mailers.smtp.host' => $mail['smtp_host'],
            'mail.mailers.smtp.port' => (int) $mail['smtp_port'],
            'mail.mailers.smtp.encryption' => $encryption === 'none' ? null : $encryption,
            'mail.mailers.smtp.username' => $mail['smtp_username'],
            'mail.mailers.smtp.password' => $mail['smtp_password'],
            'mail.mailers.smtp.timeout' => (int) $mail['smtp_timeout'],
            'mail.from.address' => $mail['sender_email'],
            'mail.from.name' => $mail['sender_name'],
        ]);
    }
}
