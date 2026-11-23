<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per user that the realism layer is allowed to author as. Every row is a
 * real `users` record — no invented accounts, no imported author records.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('realism_authors', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->integer('user_id')->unique();
            $table->json('topic_affinity')->nullable();
            $table->json('voice_profile')->nullable();
            $table->string('tier', 8)->default('mid');
            $table->unsignedInteger('seeded_answer_count')->default(0);
            $table->timestamp('last_seeded_at')->nullable();
            $table->text('bio_override')->nullable();
            $table->string('avatar_ref')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['active', 'tier'], 'realism_authors_active_tier');
            $table->index('last_seeded_at', 'realism_authors_last_seeded');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('realism_authors');
    }
};
