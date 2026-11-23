<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B5/§2: an author's mapped `users.created_at` can postdate their oldest imported item
 * (the account was created during the import). `joined_at_override` records the implied
 * join date without touching the `users` row; the verifier and the profile page read it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('realism_authors', function (Blueprint $table) {
            if (! Schema::hasColumn('realism_authors', 'joined_at_override')) {
                $table->date('joined_at_override')->nullable()->after('last_seeded_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('realism_authors', function (Blueprint $table) {
            if (Schema::hasColumn('realism_authors', 'joined_at_override')) {
                $table->dropColumn('joined_at_override');
            }
        });
    }
};
