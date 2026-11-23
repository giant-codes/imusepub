<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hash log of every string the realism voice layer has produced, so the same
 * answer or reply text cannot repeat inside the rolling duplicate window.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('realism_phrase_log', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('kind', 12); // answer | reply | question
            $table->string('hash', 64);
            $table->unsignedBigInteger('content_id')->nullable();
            $table->timestamps();

            $table->unique(['kind', 'hash'], 'realism_phrase_unique');
            $table->index('id', 'realism_phrase_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('realism_phrase_log');
    }
};
