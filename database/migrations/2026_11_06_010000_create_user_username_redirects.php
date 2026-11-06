<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PART C — retired usernames. Phase 2b renamed handles (long numeric tails stripped) and folded
 * merged accounts, so 294 of production's /user/<handle> URLs would 404 after the dump import.
 * This records the retired handle and where it now points, and userByName() 301s to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_username_redirects')) {
            return;
        }

        Schema::create('user_username_redirects', function (Blueprint $table): void {
            $table->string('username', 191)->primary();
            $table->integer('user_id');
            $table->timestamp('created_at')->useCurrent();
            $table->index('user_id', 'user_username_redirects_user_index');
        });
    }

    public function down(): void
    {
        // Additive; keep it.
    }
};
