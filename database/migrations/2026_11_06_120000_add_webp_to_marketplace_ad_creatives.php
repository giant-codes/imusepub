<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive: a marketplace ad creative may carry a much lighter animated WebP sibling next to
 * the uploaded GIF, plus a still WebP used for the prefers-reduced-motion source. The GIF stays
 * as the final fallback, so nothing breaks when no converter is available.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('marketplace_ad_creatives') && ! Schema::hasColumn('marketplace_ad_creatives', 'webp_path')) {
            Schema::table('marketplace_ad_creatives', function (Blueprint $table): void {
                $table->string('webp_path', 255)->nullable()->after('gif_path');
                $table->unsignedBigInteger('webp_bytes')->default(0)->after('gif_bytes');
            });
        }
        if (Schema::hasTable('marketplace_ad_creatives') && ! Schema::hasColumn('marketplace_ad_creatives', 'still_path')) {
            Schema::table('marketplace_ad_creatives', function (Blueprint $table): void {
                $table->string('still_path', 255)->nullable()->after('webp_path');
            });
        }
    }

    public function down(): void
    {
        // Additive: preserve.
    }
};
