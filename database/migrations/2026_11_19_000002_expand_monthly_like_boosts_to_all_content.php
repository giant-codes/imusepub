<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('scheduled_discussion_like_boosts') && ! Schema::hasTable('content_monthly_like_boosts')) {
            Schema::rename('scheduled_discussion_like_boosts', 'content_monthly_like_boosts');
        }

        if (! Schema::hasTable('content_monthly_like_boosts')) {
            return;
        }

        if (! Schema::hasColumn('content_monthly_like_boosts', 'anchor_at')) {
            Schema::table('content_monthly_like_boosts', function (Blueprint $table): void {
                $table->dateTime('anchor_at')->nullable()->after('content_id');
            });
        }

        if (! Schema::hasColumn('content_monthly_like_boosts', 'next_month_number')) {
            Schema::table('content_monthly_like_boosts', function (Blueprint $table): void {
                $table->unsignedInteger('next_month_number')->default(1)->after('next_boost_at');
            });
        }

        DB::statement('UPDATE content_monthly_like_boosts b JOIN questions q ON q.id = b.content_id SET b.anchor_at = q.created_at WHERE b.content_type = \'question\' AND b.anchor_at IS NULL');
        DB::statement('UPDATE content_monthly_like_boosts b JOIN answers a ON a.id = b.content_id SET b.anchor_at = a.created_at WHERE b.content_type = \'answer\' AND b.anchor_at IS NULL');
        DB::statement('UPDATE content_monthly_like_boosts b JOIN answer_comments c ON c.id = b.content_id SET b.anchor_at = c.created_at WHERE b.content_type = \'comment\' AND b.anchor_at IS NULL');
    }

    public function down(): void
    {
        // Keep the tracker and its history when rolling back the application code.
    }
};
