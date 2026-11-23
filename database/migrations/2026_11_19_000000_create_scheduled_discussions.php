<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_discussions', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->dateTime('scheduled_at');
            $table->string('status', 20)->default('scheduled');
            $table->json('payload');
            $table->integer('published_question_id')->nullable()->unique();
            $table->unsignedBigInteger('created_by_admin_id')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'scheduled_at'], 'scheduled_discussions_due');
            $table->foreign('published_question_id')->references('id')->on('questions')->nullOnDelete();
            $table->foreign('created_by_admin_id')->references('id')->on('admin_accounts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_discussions');
    }
};
