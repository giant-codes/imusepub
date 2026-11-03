<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per (member, thread, channel) share.
 *
 * The popup wants a username for a "shared a thread" card, so only signed-in shares are
 * recorded; the composite unique keeps a double-click from inflating the count.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('question_shares')) {
            return;
        }

        Schema::create('question_shares', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('question_id');
            $table->string('channel', 20)->default('link');
            $table->timestamp('created_at')->nullable();

            $table->unique(['user_id', 'question_id', 'channel'], 'uniq_question_share');
            $table->index('created_at', 'question_shares_created_at_index');
            $table->index('question_id', 'question_shares_question_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_shares');
    }
};
