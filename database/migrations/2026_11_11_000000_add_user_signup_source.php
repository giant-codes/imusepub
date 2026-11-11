<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || Schema::hasColumn('users', 'signup_source')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            // Default-deny: any account created outside the explicit signup flows
            // must identify its origin before it can receive member email.
            $table->string('signup_source', 24)->default('imported');
        });

        DB::table('users')->whereRaw('LOWER(email) LIKE ?', ['%@email.com'])
            ->update(['signup_source' => 'imported', 'email_verified_at' => null]);

        DB::table('users')->whereRaw('LOWER(email) NOT LIKE ?', ['%@email.com'])
            ->update(['signup_source' => DB::raw("CASE WHEN email_verified_at IS NULL THEN 'legacy' ELSE 'legacy_verified' END")]);
    }

    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'signup_source')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('signup_source');
            });
        }
    }
};
