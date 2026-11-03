<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('telegram_connection_proofs')) {
            Schema::create('telegram_connection_proofs', function (Blueprint $table) {
                $table->id();
                $table->integer('user_id');
                $table->bigInteger('telegram_channel_id');
                $table->string('telegram_username', 120);
                $table->string('title', 180);
                $table->text('description')->nullable();
                $table->char('token_hash', 64)->unique();
                $table->dateTime('created_at');
                $table->dateTime('expires_at')->index();
                $table->dateTime('consumed_at')->nullable();
                $table->integer('connected_channel_id')->nullable();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('connected_channel_id')->references('id')->on('telegram_channels')->nullOnDelete();
                $table->index(['user_id', 'expires_at']);
                $table->index(['telegram_channel_id', 'expires_at']);
            });
        }
        if (! Schema::hasTable('telegram_change_clock')) {
            Schema::create('telegram_change_clock', function (Blueprint $table) {
                $table->unsignedTinyInteger('id')->primary();
                $table->unsignedBigInteger('version')->default(0);
            });
        }
        DB::table('telegram_change_clock')->insertOrIgnore(['id' => 1, 'version' => 0]);
        if (! Schema::hasColumn('telegram_posts', 'change_version')) {
            Schema::table('telegram_posts', function (Blueprint $table) {
                $table->unsignedBigInteger('change_version')->default(0);
                $table->index(['channel_id', 'change_version'], 'telegram_posts_channel_change');
            });
        }
    }

    public function down(): void
    {
        // Recovery uses the checkpoint. Never discard newly recorded proof/change state automatically.
    }
};
