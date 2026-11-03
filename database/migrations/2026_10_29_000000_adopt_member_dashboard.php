<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        $schema = file_get_contents(database_path('schema/quesvi.sql'));
        preg_match_all('/CREATE TABLE `([a-z_]+)`\s*\(.*?\)\s*ENGINE=[^;]+;/s', $schema, $tables, PREG_SET_ORDER);
        if (count($tables) !== 20) { throw new RuntimeException('The application schema must define exactly 20 tables.'); }
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($tables as $table) {
                if (!Schema::hasTable($table[1])) { DB::unprepared($table[0]); }
            }
        } finally { DB::statement('SET FOREIGN_KEY_CHECKS=1'); }
        if (!Schema::hasColumn('users', 'remember_token')) {
            Schema::table('users', fn (Blueprint $table) => $table->rememberToken());
        }
    }
    public function down(): void {
        // Imported member data and adopted tables are intentionally preserved.
    }
};
