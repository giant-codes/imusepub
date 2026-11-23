<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seeds the site email identity and Hostinger SMTP defaults so transactional
 * email has a default sender and SMTP server. Credentials come from the app
 * environment or from the administrator.
 *
 * Existing values are never overwritten: the admin can change any of these from
 * Admin -> Settings -> Email and the saved value wins.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('quesvi_admin_settings')) {
            return;
        }

        $plain = [
            'sender_name' => 'iMusePub',
            'sender_email' => 'info@darkquora.com',
            'reply_to_email' => 'info@darkquora.com',
            'smtp_host' => 'smtp.hostinger.com',
            'smtp_port' => '587',
            'smtp_username' => 'info@darkquora.com',
            'smtp_encryption' => 'tls',
            'smtp_timeout' => '30',
        ];

        foreach ($plain as $key => $value) {
            if (DB::table('quesvi_admin_settings')->where('setting_key', $key)->exists()) {
                continue;
            }
            DB::table('quesvi_admin_settings')->insert([
                'setting_key' => $key,
                'setting_value' => $value,
                'encrypted' => 0,
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Settings are configuration records; keep them.
    }
};
