<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Small key/value store for realism bookkeeping that is not modelled elsewhere:
 * the sitemap dirty flag, last report run, follow-up cursor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('realism_state', function (Blueprint $table): void {
            $table->string('state_key', 64)->primary();
            $table->json('state_value')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('realism_state');
    }
};
