<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('telegram_channels', 'history_exhausted_before')) {
            Schema::table('telegram_channels', fn (Blueprint $table) => $table->bigInteger('history_exhausted_before')->nullable());
        }
    }

    public function down(): void
    {
        // Retain sync state; recovery never deletes existing content or media.
    }
};
