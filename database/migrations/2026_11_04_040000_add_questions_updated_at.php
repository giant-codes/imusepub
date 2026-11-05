<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3b — `questions.updated_at`.
 *
 * Gives dateModified a real column to read (it currently borrows verified_at). Additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('questions', 'updated_at')) {
            DB::statement('ALTER TABLE `questions` ADD COLUMN `updated_at` TIMESTAMP NULL DEFAULT NULL AFTER `created_at`');
        }
    }

    public function down(): void
    {
        // Additive.
    }
};
