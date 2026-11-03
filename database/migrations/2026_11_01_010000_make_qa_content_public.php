<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        foreach (['questions', 'answers'] as $table) {
            DB::table($table)
                ->where(function ($query) {
                    $query->whereNull('audience')->orWhere('audience', '<>', 'public');
                })
                ->update(['audience' => 'public']);

            DB::statement("ALTER TABLE `{$table}` ALTER COLUMN `audience` SET DEFAULT 'public'");
        }
    }

    public function down(): void
    {
        // Keep published content public when rolling back unrelated migrations.
    }
};
