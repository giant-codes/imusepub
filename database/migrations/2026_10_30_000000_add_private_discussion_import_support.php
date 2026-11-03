<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('imported_discussion_authors')) {
            Schema::create('imported_discussion_authors', function (Blueprint $table): void {
                $table->integer('id', true);
                $table->char('source_scope_hash', 64);
                $table->char('source_author_key', 64);
                $table->string('display_name', 255);
                $table->timestamp('created_at')->useCurrent();
                $table->unique(['source_scope_hash', 'source_author_key'], 'import_author_source_unique');
            });
        }

        foreach (['questions', 'answers', 'answer_comments'] as $tableName) {
            if (! Schema::hasColumn($tableName, 'imported_author_id')) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                    $table->integer('user_id')->nullable()->change();
                    $table->integer('imported_author_id')->nullable()->after('user_id');
                    $table->foreign('imported_author_id', 'fk_'.$tableName.'_imported_author')
                        ->references('id')->on('imported_discussion_authors')->restrictOnDelete();
                    $table->index('imported_author_id', $tableName.'_imported_author_index');
                });
            }
        }

        if (! Schema::hasTable('discussion_import_batches')) {
            Schema::create('discussion_import_batches', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->char('source_root_hash', 64);
                $table->char('profile_hash', 64);
                $table->string('parser_version', 32);
                $table->string('status', 24);
                $table->json('aggregate_counts')->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->timestamp('completed_at')->nullable();
                $table->index(['source_root_hash', 'created_at'], 'discussion_import_batch_source');
            });
        }

        if (! Schema::hasTable('discussion_import_files')) {
            Schema::create('discussion_import_files', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->uuid('batch_id');
                $table->char('source_key', 64);
                $table->char('content_sha256', 64);
                $table->unsignedBigInteger('byte_size');
                $table->unsignedInteger('source_order');
                $table->string('status', 24);
                $table->unsignedInteger('question_count')->default(0);
                $table->unsignedInteger('answer_count')->default(0);
                $table->unsignedInteger('reply_count')->default(0);
                $table->string('error_code', 64)->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->timestamp('completed_at')->nullable();
                $table->foreign('batch_id')->references('id')->on('discussion_import_batches')->restrictOnDelete();
                $table->unique(['source_key', 'content_sha256'], 'discussion_import_file_version');
                $table->index('content_sha256', 'discussion_import_file_content');
            });
        }

        if (! Schema::hasTable('discussion_import_records')) {
            Schema::create('discussion_import_records', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('file_id');
                $table->char('source_record_key', 64)->unique();
                $table->char('parent_record_key', 64)->nullable();
                $table->string('record_type', 16);
                $table->unsignedInteger('source_order');
                $table->char('content_sha256', 64);
                $table->integer('imported_author_id')->nullable();
                $table->string('target_type', 16)->nullable();
                $table->integer('target_id')->nullable();
                $table->text('original_date_cipher')->nullable();
                $table->string('date_precision', 24)->nullable();
                $table->longText('original_payload_cipher');
                $table->string('status', 24);
                $table->string('error_code', 64)->nullable();
                $table->timestamp('parsed_at')->useCurrent();
                $table->timestamp('imported_at')->nullable();
                $table->foreign('file_id')->references('id')->on('discussion_import_files')->restrictOnDelete();
                $table->foreign('imported_author_id')->references('id')->on('imported_discussion_authors')->restrictOnDelete();
                $table->index(['file_id', 'source_order'], 'discussion_import_record_order');
                $table->index(['target_type', 'target_id'], 'discussion_import_record_target');
            });
        }

        if (! Schema::hasTable('discussion_import_counters')) {
            Schema::create('discussion_import_counters', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('import_record_id');
                $table->unsignedInteger('source_order');
                $table->string('marker_type', 24)->default('triangle');
                $table->unsignedInteger('raw_value');
                // Keep unresolved until the source header is verified. Once mapped, a
                // genuine answer-header count is a historical answer-like baseline,
                // separate from native reaction rows and never copied into questions/replies.
                $table->string('mapping_status', 24)->default('unresolved');
                $table->text('raw_marker_cipher');
                $table->timestamp('created_at')->useCurrent();
                $table->foreign('import_record_id')->references('id')->on('discussion_import_records')->restrictOnDelete();
                $table->unique(['import_record_id', 'source_order'], 'discussion_import_counter_order');
            });
        }
    }

    public function down(): void
    {
        // Import provenance and historical content are deliberately retained.
        // Recovery must be batch-scoped and dependency-aware, never a blanket schema rollback.
    }
};
