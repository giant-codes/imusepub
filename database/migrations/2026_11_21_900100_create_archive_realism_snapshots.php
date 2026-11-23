<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whole-row snapshots written before any archive mutation, so a run is reversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archive_realism_snapshots', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('run_id', 40)->index();
            $table->string('entity_type', 24);
            $table->unsignedBigInteger('entity_id');
            $table->json('row_snapshot');
            $table->string('step', 32)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['run_id', 'entity_type'], 'archive_snap_run_entity');
            $table->index(['entity_type', 'entity_id'], 'archive_snap_entity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_realism_snapshots');
    }
};
