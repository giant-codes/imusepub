<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('social_accounts')) {
            Schema::create('social_accounts', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->integer('user_id');
                $table->string('provider', 24);
                $table->string('provider_user_id', 255);
                $table->string('email', 100)->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->unique(['provider', 'provider_user_id'], 'social_accounts_provider_subject_unique');
                $table->unique(['user_id', 'provider'], 'social_accounts_user_provider_unique');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'email')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('email', 100)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('social_accounts');

        // Keep email nullable if a Telegram-only member has been created since migration.
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'email') && !DB::table('users')->whereNull('email')->exists()) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('email', 100)->nullable(false)->change();
            });
        }
    }
};
