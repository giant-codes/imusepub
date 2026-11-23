<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_discussion_like_boosts', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('content_type', 16);
            $table->unsignedBigInteger('content_id');
            $table->dateTime('next_boost_at');
            $table->dateTime('last_boosted_at')->nullable();
            $table->unsignedInteger('total_boosts')->default(0);
            $table->timestamps();

            $table->unique(['content_type', 'content_id'], 'scheduled_like_boost_target');
            $table->index(['next_boost_at', 'id'], 'scheduled_like_boost_due');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_discussion_like_boosts');
    }
};
