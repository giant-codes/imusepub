<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 — provenance flag. Default false everywhere; where true the schema emits
 * `digitalSourceType: TrainedAlgorithmicMediaDigitalSource`.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['questions', 'answers'] as $table) {
            if (Schema::hasColumn($table, 'authored_by_ai')) {
                continue;
            }
            DB::statement('ALTER TABLE `'.$table.'` ADD COLUMN `authored_by_ai` TINYINT(1) NOT NULL DEFAULT 0 AFTER `edited_once`');
        }
    }

    public function down(): void
    {
        // Additive; keep it.
    }
};
