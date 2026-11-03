<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qa_drafts')) {
            Schema::create('qa_drafts', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->integer('user_id');
                $t->string('kind', 12);
                $t->integer('question_id')->nullable();
                $t->longText('payload');
                $t->unsignedInteger('version')->default(0);
                $t->string('status', 16)->default('draft');
                $t->string('published_type', 12)->nullable();
                $t->integer('published_id')->nullable();
                $t->dateTime('created_at');
                $t->dateTime('updated_at');
                $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $t->foreign('question_id')->references('id')->on('questions')->cascadeOnDelete();
                $t->index(['user_id', 'status', 'updated_at']);
            });
        }
        if (! Schema::hasTable('qa_draft_operations')) {
            Schema::create('qa_draft_operations', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->integer('user_id');
                $t->uuid('draft_id')->nullable();
                $t->uuid('operation_key');
                $t->string('action', 16);
                $t->string('payload_hash', 64);
                $t->longText('result_json')->nullable();
                $t->dateTime('created_at');
                $t->unique(['user_id', 'operation_key']);
                $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $t->index('draft_id');
            });
        }
        if (! Schema::hasTable('qa_attachments')) {
            Schema::create('qa_attachments', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->integer('user_id');
                $t->uuid('draft_id')->nullable();
                $t->string('content_type', 12)->nullable();
                $t->integer('content_id')->nullable();
                $t->string('storage_name', 80);
                $t->string('mime', 80);
                $t->string('original_name', 250);
                $t->unsignedBigInteger('bytes');
                $t->string('media_type', 12);
                $t->dateTime('created_at');
                $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $t->foreign('draft_id')->references('id')->on('qa_drafts')->nullOnDelete();
                $t->index(['content_type', 'content_id']);
                $t->index(['draft_id', 'user_id']);
            });
        }
        if (! Schema::hasTable('moderation_permissions')) {
            Schema::create('moderation_permissions', function (Blueprint $t) {
                $t->integer('user_id')->primary();
                $t->dateTime('granted_at');
                $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
        if (! Schema::hasTable('content_reports')) {
            Schema::create('content_reports', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->integer('reporter_id');
                $t->string('target_type', 12);
                $t->integer('target_id');
                $t->string('reason', 40);
                $t->text('note')->nullable();
                $t->string('state', 16)->default('open');
                $t->integer('resolved_by')->nullable();
                $t->dateTime('resolved_at')->nullable();
                $t->dateTime('created_at');
                $t->foreign('reporter_id')->references('id')->on('users')->cascadeOnDelete();
                $t->foreign('resolved_by')->references('id')->on('users')->nullOnDelete();
                $t->index(['state', 'id']);
                $t->index(['target_type', 'target_id']);
            });
        }
        if (! Schema::hasTable('moderation_audits')) {
            Schema::create('moderation_audits', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->integer('actor_user_id')->nullable();
                $t->string('target_type', 20);
                $t->string('target_id', 40);
                $t->string('action', 24);
                $t->text('reason');
                $t->longText('metadata_json')->nullable();
                $t->dateTime('created_at');
                $t->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
                $t->index(['target_type', 'target_id']);
            });
        }
    }

    public function down(): void
    { /* Intentionally retain additive user content. Recover through the protected checkpoint; never discard posts, drafts or moderation history automatically. */
    }
};
