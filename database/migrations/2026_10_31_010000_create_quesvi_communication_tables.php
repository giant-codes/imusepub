<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('email_notification_preferences')) {
            Schema::create('email_notification_preferences', function (Blueprint $table) {
                $table->integer('user_id')->primary();
                $table->longText('preferences_json')->nullable();
                $table->string('unsubscribe_token_hash', 64)->nullable()->unique();
                $table->dateTime('updated_at')->nullable();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
        if (! Schema::hasTable('mail_delivery_logs')) {
            Schema::create('mail_delivery_logs', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('dedupe_key', 100)->nullable()->unique();
                $table->string('recipient_hash', 64)->nullable();
                $table->string('template', 80);
                $table->string('status', 20)->default('queued');
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->string('failure_class', 120)->nullable();
                $table->dateTime('sent_at')->nullable();
                $table->dateTime('created_at');
                $table->index(['status', 'id']);
            });
        }
        if (! Schema::hasTable('email_templates')) {
            Schema::create('email_templates', function (Blueprint $table) {
                $table->string('template_key', 80)->primary();
                $table->string('subject', 200);
                $table->string('heading', 200);
                $table->longText('body');
                $table->string('button_text', 80)->nullable();
                $table->dateTime('updated_at')->nullable();
            });
        }
        if (! Schema::hasTable('conversations')) {
            Schema::create('conversations', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->dateTime('created_at');
                $table->dateTime('updated_at');
                $table->index('updated_at');
            });
        }
        if (! Schema::hasTable('conversation_participants')) {
            Schema::create('conversation_participants', function (Blueprint $table) {
                $table->bigInteger('conversation_id')->unsigned();
                $table->integer('user_id');
                $table->dateTime('last_read_at')->nullable();
                $table->boolean('muted')->default(false);
                $table->boolean('hidden_for_user')->default(false);
                $table->dateTime('created_at');
                $table->primary(['conversation_id', 'user_id']);
                $table->foreign('conversation_id')->references('id')->on('conversations')->cascadeOnDelete();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->index(['user_id', 'hidden_for_user']);
            });
        }
        if (! Schema::hasTable('private_messages')) {
            Schema::create('private_messages', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->bigInteger('conversation_id')->unsigned();
                $table->string('sender_type', 12);
                $table->integer('sender_user_id')->nullable();
                $table->unsignedBigInteger('sender_admin_id')->nullable();
                $table->text('body');
                $table->dateTime('created_at');
                $table->dateTime('deleted_at')->nullable();
                $table->foreign('conversation_id')->references('id')->on('conversations')->cascadeOnDelete();
                $table->foreign('sender_user_id')->references('id')->on('users')->nullOnDelete();
                $table->foreign('sender_admin_id')->references('id')->on('admin_accounts')->nullOnDelete();
                $table->index(['conversation_id', 'id']);
            });
        }
        if (! Schema::hasTable('user_blocks')) {
            Schema::create('user_blocks', function (Blueprint $table) {
                $table->integer('user_id');
                $table->integer('blocked_user_id');
                $table->dateTime('created_at');
                $table->primary(['user_id', 'blocked_user_id']);
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('blocked_user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
        if (! Schema::hasTable('message_reports')) {
            Schema::create('message_reports', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->bigInteger('message_id')->unsigned();
                $table->integer('reporter_id');
                $table->string('reason', 40);
                $table->text('note')->nullable();
                $table->string('state', 16)->default('open');
                $table->unsignedBigInteger('resolved_by')->nullable();
                $table->dateTime('resolved_at')->nullable();
                $table->dateTime('created_at');
                $table->foreign('message_id')->references('id')->on('private_messages')->cascadeOnDelete();
                $table->foreign('reporter_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('resolved_by')->references('id')->on('admin_accounts')->nullOnDelete();
                $table->index(['state', 'id']);
            });
        }
        if (! Schema::hasTable('admin_announcements')) {
            Schema::create('admin_announcements', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('title', 180);
                $table->text('message');
                $table->string('audience', 30)->default('all');
                $table->boolean('dismissible')->default(true);
                $table->dateTime('starts_at')->nullable();
                $table->dateTime('ends_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->dateTime('created_at');
                $table->foreign('created_by')->references('id')->on('admin_accounts')->nullOnDelete();
            });
        }
        if (! Schema::hasTable('admin_feature_flags')) {
            Schema::create('admin_feature_flags', function (Blueprint $table) {
                $table->string('flag_key', 80)->primary();
                $table->boolean('enabled')->default(true);
                $table->dateTime('updated_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        // Preserve communication and audit records; restore from the protected database checkpoint if needed.
    }
};
