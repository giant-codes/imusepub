<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The mapped status is longer than the provisional 24-character field.
        Schema::table('discussion_import_counters', function (Blueprint $table): void {
            $table->string('mapping_status', 40)->default('unresolved')->change();
        });
        foreach (['questions', 'answers', 'answer_comments'] as $tableName) {
            foreach (['imported_author_status', 'historical_source_date', 'historical_date_precision'] as $column) {
                if (! Schema::hasColumn($tableName, $column)) {
                    Schema::table($tableName, function (Blueprint $table) use ($column): void {
                        match ($column) {
                            'imported_author_status' => $table->string($column, 32)->nullable(),
                            'historical_source_date' => $table->string($column, 64)->nullable(),
                            default => $table->string($column, 16)->nullable(),
                        };
                    });
                }
            }
        }

        if (! Schema::hasTable('historical_answer_like_baselines')) {
            Schema::create('historical_answer_like_baselines', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('answer_import_record_id')->unique();
                $table->integer('answer_id')->unique();
                $table->char('source_record_key', 64)->unique();
                $table->unsignedInteger('like_count');
                $table->timestamp('imported_at')->useCurrent();
                $table->foreign('answer_import_record_id')->references('id')->on('discussion_import_records')->restrictOnDelete();
                $table->foreign('answer_id')->references('id')->on('answers')->cascadeOnDelete();
                $table->foreign('source_record_key')->references('source_record_key')->on('discussion_import_records')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('discussion_import_units')) {
            Schema::create('discussion_import_units', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->uuid('batch_id');
                $table->char('source_unit_key', 64)->unique();
                $table->char('source_sha256', 64);
                $table->char('unit_fingerprint', 64);
                $table->string('parser_version', 32);
                $table->string('profile_version', 32);
                $table->string('schema_version', 64);
                $table->integer('question_id')->nullable();
                $table->string('status', 24);
                $table->timestamp('imported_at')->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->foreign('question_id')->references('id')->on('questions')->restrictOnDelete();
                $table->foreign('batch_id')->references('id')->on('discussion_import_batches')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('discussion_import_batch_files')) {
            Schema::create('discussion_import_batch_files', function (Blueprint $table): void {
                $table->uuid('batch_id');
                $table->unsignedBigInteger('file_id');
                $table->timestamp('created_at')->useCurrent();
                $table->primary(['batch_id', 'file_id'], 'discussion_import_batch_file_primary');
                $table->foreign('batch_id')->references('id')->on('discussion_import_batches')->restrictOnDelete();
                $table->foreign('file_id')->references('id')->on('discussion_import_files')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('discussion_import_unit_conflicts')) {
            Schema::create('discussion_import_unit_conflicts', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->uuid('batch_id');
                $table->char('source_unit_key', 64);
                $table->char('expected_fingerprint', 64)->nullable();
                $table->char('observed_fingerprint', 64)->nullable();
                $table->string('error_code', 64);
                $table->timestamp('created_at')->useCurrent();
                $table->foreign('batch_id')->references('id')->on('discussion_import_batches')->restrictOnDelete();
                $table->unique(['batch_id', 'source_unit_key', 'error_code'], 'discussion_import_conflict_once');
            });
        }
    }

    public function down(): void
    {
        // Historical records and durable receipts are preserved; no broad rollback.
    }
};
