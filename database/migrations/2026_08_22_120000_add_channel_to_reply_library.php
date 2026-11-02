<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Split the reply library by channel.
 *
 * WhatsApp answers and email answers are not interchangeable — one is capped by
 * the 24-hour session window and pairs with MSG91 templates, the other will
 * carry a subject line — so a rule must never be offered an answer from the
 * other channel's library. Every existing row is WhatsApp, which is also the
 * default, so nothing has to be backfilled.
 *
 * The table keeps its whatsapp_ name: renaming it would churn the reply rules'
 * foreign keys for no gain, and the email library will land as its own rows
 * here rather than a second table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_reply_messages', function (Blueprint $table) {
            $table->string('channel', 20)->default('whatsapp')->after('admin_id');

            // Every library page reads "this tenant's messages on this channel".
            $table->index(['admin_id', 'channel', 'name'], 'wa_reply_messages_admin_channel_idx');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_reply_messages', function (Blueprint $table) {
            $table->dropIndex('wa_reply_messages_admin_channel_idx');
            $table->dropColumn('channel');
        });
    }
};
