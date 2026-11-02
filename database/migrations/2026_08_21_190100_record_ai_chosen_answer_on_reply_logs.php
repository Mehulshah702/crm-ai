<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the AI picked, when it picked straight from the library.
 *
 * A keyword decision points at the rule branch that matched. An AI decision has
 * no branch to point at — the model chose a library message or an approved
 * template directly — so the log has to name the answer itself, or the sending
 * job would have nothing to send.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_reply_automation_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('reply_message_id')->nullable()->after('whatsapp_reply_rule_id');
            $table->unsignedBigInteger('reply_template_id')->nullable()->after('reply_message_id');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_reply_automation_logs', function (Blueprint $table) {
            $table->dropColumn(['reply_message_id', 'reply_template_id']);
        });
    }
};
