<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('admin_accounts')) {
            Schema::create('admin_accounts', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('email', 190)->unique();
                $table->string('password');
                $table->string('role', 32)->default('super_admin');
                $table->boolean('active')->default(true);
                $table->boolean('password_change_required')->default(true);
                $table->string('remember_token', 100)->nullable();
                $table->dateTime('last_login_at')->nullable();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
            });
        }

        if (! Schema::hasTable('admin_password_resets')) {
            Schema::create('admin_password_resets', function (Blueprint $table) {
                $table->string('email', 190)->primary();
                $table->string('token', 64);
                $table->dateTime('expires_at');
                $table->dateTime('created_at');
            });
        }

        if (! Schema::hasTable('admin_audit_logs')) {
            Schema::create('admin_audit_logs', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->string('action', 80);
                $table->string('target_type', 40)->nullable();
                $table->string('target_id', 80)->nullable();
                $table->longText('before_json')->nullable();
                $table->longText('after_json')->nullable();
                $table->text('reason')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->dateTime('created_at');
                $table->index(['target_type', 'target_id']);
                $table->index(['action', 'created_at']);
                $table->foreign('admin_id')->references('id')->on('admin_accounts')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('moderation_submissions')) {
            Schema::create('moderation_submissions', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->integer('user_id')->nullable();
                $table->string('kind', 16);
                $table->integer('question_id')->nullable();
                $table->integer('answer_id')->nullable();
                $table->string('draft_id', 36)->nullable();
                $table->longText('payload_json');
                $table->string('status', 24)->default('pending_review');
                $table->text('review_reason')->nullable();
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->dateTime('submitted_at');
                $table->dateTime('reviewed_at')->nullable();
                $table->dateTime('created_at');
                $table->dateTime('updated_at');
                $table->index(['status', 'kind', 'id']);
                $table->index(['user_id', 'status']);
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
                $table->foreign('question_id')->references('id')->on('questions')->nullOnDelete();
                $table->foreign('answer_id')->references('id')->on('answers')->nullOnDelete();
                $table->foreign('reviewed_by')->references('id')->on('admin_accounts')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('content_revisions')) {
            Schema::create('content_revisions', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('content_type', 16);
                $table->string('content_id', 32);
                $table->longText('before_json');
                $table->longText('after_json');
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->text('reason')->nullable();
                $table->dateTime('created_at');
                $table->index(['content_type', 'content_id', 'id']);
                $table->foreign('admin_id')->references('id')->on('admin_accounts')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('content_like_adjustments')) {
            Schema::create('content_like_adjustments', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('content_type', 16);
                $table->unsignedBigInteger('content_id');
                $table->integer('adjustment')->default(0);
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->string('reason', 500);
                $table->dateTime('created_at');
                $table->index(['content_type', 'content_id']);
                $table->foreign('admin_id')->references('id')->on('admin_accounts')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('user_profile_details')) {
            Schema::create('user_profile_details', function (Blueprint $table) {
                $table->integer('user_id')->primary();
                $table->char('country_code', 2)->nullable();
                $table->string('location', 120)->nullable();
                $table->string('bio', 500)->nullable();
                $table->string('account_status', 24)->default('active');
                $table->boolean('country_locked')->default(false);
                $table->text('admin_note')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->index(['account_status', 'user_id']);
            });
        }

        if (! Schema::hasTable('question_seo')) {
            Schema::create('question_seo', function (Blueprint $table) {
                $table->integer('question_id')->primary();
                $table->string('seo_title', 200)->nullable();
                $table->string('meta_description', 320)->nullable();
                $table->string('slug', 220)->nullable();
                $table->string('canonical_url', 500)->nullable();
                $table->boolean('noindex')->default(false);
                $table->string('social_title', 200)->nullable();
                $table->string('social_description', 320)->nullable();
                $table->string('social_image', 500)->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->foreign('question_id')->references('id')->on('questions')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('quesvi_admin_settings')) {
            Schema::create('quesvi_admin_settings', function (Blueprint $table) {
                $table->string('setting_key', 120)->primary();
                $table->longText('setting_value')->nullable();
                $table->boolean('encrypted')->default(false);
                $table->dateTime('updated_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        // Retain audit, moderation, and configuration records; restore only from the protected database checkpoint.
    }
};
