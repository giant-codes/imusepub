<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Companion to the email_verified_at index: `questions_activity_created_at_index` was also
 * added out-of-band on live (activity-feed ordering) and was missing from local and from
 * `migrations`. Declare it and mark it applied WITHOUT re-running on live.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->index(['created_at', 'id'], 'questions_activity_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropIndex('questions_activity_created_at_index');
        });
    }
};
