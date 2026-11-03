<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('topic_admin_metadata')) {
            Schema::create('topic_admin_metadata', function (Blueprint $table) {
                $table->integer('topic_id')->primary();
                $table->text('description')->nullable();
                $table->string('icon', 80)->nullable();
                $table->string('seo_title', 200)->nullable();
                $table->string('meta_description', 320)->nullable();
                $table->boolean('featured')->default(false);
                $table->boolean('hidden')->default(false);
                $table->dateTime('updated_at')->nullable();
                $table->foreign('topic_id')->references('id')->on('topics')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        // Keep topic metadata for preservation; restore from backup only when explicitly requested.
    }
};
