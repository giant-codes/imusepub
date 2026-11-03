<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Publisher-authored guides: the layer above the community threads.
     *
     * A guide belongs to exactly one topic, has a named author (a real account, not an imported
     * handle), and is written rather than posted. `published_at` is null while a draft, so the
     * row can exist before it is visible.
     */
    public function up(): void
    {
        if (Schema::hasTable('guides')) {
            return;
        }

        Schema::create('guides', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 200)->unique();
            $table->string('title', 255);
            $table->integer('topic_id');
            $table->integer('author_id')->nullable();
            $table->longText('body');
            $table->dateTime('published_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('created_at')->nullable();

            $table->index('topic_id');
            $table->index('published_at');

            $table->foreign('topic_id')->references('id')->on('topics')->cascadeOnDelete();
            $table->foreign('author_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Additive; the table is cheap to recreate and the content lives in the seed tool.
    }
};
