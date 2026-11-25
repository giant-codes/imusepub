<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `users_email_verified_at_index` was added out-of-band on both servers during the restore
 * triage, which left a provenance hole: a `migrate:fresh` would lose it, and the next dump
 * would carry it while `migrations` said nothing. Declare it properly and mark it applied on
 * both sides WITHOUT re-running (the index already exists on both).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->index('email_verified_at', 'users_email_verified_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_email_verified_at_index');
        });
    }
};
