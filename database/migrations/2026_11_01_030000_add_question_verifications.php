<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * "Still working?" verification.
     *
     * A thread accumulates one row per distinct verifier; three distinct verifiers (or one
     * moderator) mark it verified. Verification ages out of the hub index block after 180
     * days, which is what `questions.verified_at` is indexed for.
     */
    public function up(): void
    {
        if (! Schema::hasTable('question_verifications')) {
            Schema::create('question_verifications', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('question_id');
                $table->integer('user_id');
                $table->timestamp('created_at')->nullable();

                $table->unique(['question_id', 'user_id'], 'uniq_question_verifications_question_user');
                $table->index('question_id', 'question_verifications_question_id_index');
                $table->foreign('question_id', 'fk_question_verifications_question')->references('id')->on('questions')->cascadeOnDelete();
                $table->foreign('user_id', 'fk_question_verifications_user')->references('id')->on('users')->cascadeOnDelete();
            });
        }

        if (! Schema::hasColumn('questions', 'verified_at')) {
            DB::statement('ALTER TABLE `questions` ADD COLUMN `verified_at` TIMESTAMP NULL DEFAULT NULL');
            DB::statement('ALTER TABLE `questions` ADD INDEX `questions_verified_at_index` (`verified_at`)');
        }
    }

    public function down(): void
    {
        // Additive; leave the table, column and index in place.
    }
};
