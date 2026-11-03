<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Private messaging is delivered through the admin inbox: a member's message is
 * only surfaced to the admin, who replies "as" the member who was messaged.
 *
 * These columns let the app track that exchange without touching message bodies:
 *  - awaiting_user_id   the member whose message is (still) waiting for a reply
 *  - admin_notified_at  when the admin was last emailed about an inbound message
 *  - admin_replied_at    when the admin last answered, used as the reminder anchor
 *  - member_reminded_at  when the member was last reminded about an unread reply
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('conversations')) {
            return;
        }
        Schema::table('conversations', function (Blueprint $table) {
            if (! Schema::hasColumn('conversations', 'awaiting_user_id')) {
                $table->integer('awaiting_user_id')->nullable();
            }
            if (! Schema::hasColumn('conversations', 'admin_notified_at')) {
                $table->dateTime('admin_notified_at')->nullable();
            }
            if (! Schema::hasColumn('conversations', 'admin_replied_at')) {
                $table->dateTime('admin_replied_at')->nullable();
            }
            if (! Schema::hasColumn('conversations', 'member_reminded_at')) {
                $table->dateTime('member_reminded_at')->nullable();
            }
        });

        if (! Schema::hasIndex('conversations', 'conversations_awaiting_user_id_index')) {
            Schema::table('conversations', function (Blueprint $table) {
                $table->index('awaiting_user_id', 'conversations_awaiting_user_id_index');
            });
        }
        if (! Schema::hasIndex('conversations', 'conversations_member_reminded_at_index')) {
            Schema::table('conversations', function (Blueprint $table) {
                $table->index('member_reminded_at', 'conversations_member_reminded_at_index');
            });
        }
    }

    public function down(): void
    {
        // Communication records are preserved; columns are additive and idempotent.
    }
};
