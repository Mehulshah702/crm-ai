<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Let every matching reply automation answer, instead of only the first.
 *
 * The old unique on whatsapp_message_id allowed exactly one decision row per
 * inbound reply, which is what made "first match wins" a property of the schema
 * rather than just of the engine. Widening it to (message, automation) keeps the
 * part that matters — a webhook retry still cannot make the same automation
 * answer the same reply twice — while letting a keyword rule and a catch-all
 * rule both respond to one message.
 *
 * Rows where whatsapp_reply_automation_id is null ("nothing matched") are only
 * ever written when no automation answered at all, so the looser constraint on
 * them costs nothing: MySQL treats nulls as distinct in a unique index, but that
 * path writes at most one row per reply anyway.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_reply_automation_logs', function (Blueprint $table) {
            $table->dropUnique('whatsapp_reply_automation_logs_whatsapp_message_id_unique');
            $table->unique(['whatsapp_message_id', 'whatsapp_reply_automation_id'], 'wa_reply_logs_msg_automation_unq');
        });
    }

    public function down(): void
    {
        // Collapse back to one decision per reply, keeping the earliest, or the
        // unique index below cannot be recreated.
        $duplicates = \Illuminate\Support\Facades\DB::table('whatsapp_reply_automation_logs')
            ->select('whatsapp_message_id')
            ->groupBy('whatsapp_message_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('whatsapp_message_id');

        foreach ($duplicates as $messageId) {
            $keep = \Illuminate\Support\Facades\DB::table('whatsapp_reply_automation_logs')
                ->where('whatsapp_message_id', $messageId)
                ->min('id');

            \Illuminate\Support\Facades\DB::table('whatsapp_reply_automation_logs')
                ->where('whatsapp_message_id', $messageId)
                ->where('id', '!=', $keep)
                ->delete();
        }

        Schema::table('whatsapp_reply_automation_logs', function (Blueprint $table) {
            $table->dropUnique('wa_reply_logs_msg_automation_unq');
            $table->unique('whatsapp_message_id');
        });
    }
};
