<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Let a follow-up step log its own send instead of overloading the branch's
 * own decision row.
 *
 * The unique on (whatsapp_message_id, whatsapp_reply_automation_id) allowed
 * exactly one decision row per automation per reply — right for a branch's own
 * single answer, too narrow now that a branch can queue several follow-ups off
 * the same reply. Widening it to include whatsapp_reply_rule_step_id keeps the
 * per-row guarantee (a webhook retry still cannot make the same step send
 * twice) while letting the primary answer (step id NULL) and each of its
 * follow-ups each hold their own row. MySQL treats NULL as distinct in a
 * unique index, so the primary answer still gets exactly one row per
 * (message, automation) the way it always did.
 *
 * This is NOT the mechanism that stops a whole webhook retry from
 * re-processing a message — WhatsappReplyAutomationService::process() already
 * short-circuits on the very first row it finds for that whatsapp_message_id,
 * before any automation runs. This index is the per-row safety net underneath
 * that (concurrent-worker races, and now per-step granularity), not the
 * primary defense.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_reply_automation_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('whatsapp_reply_rule_step_id')->nullable()->after('whatsapp_reply_rule_id');
        });

        Schema::table('whatsapp_reply_automation_logs', function (Blueprint $table) {
            $table->dropUnique('wa_reply_logs_msg_automation_unq');
            $table->unique(
                ['whatsapp_message_id', 'whatsapp_reply_automation_id', 'whatsapp_reply_rule_step_id'],
                'wa_reply_logs_msg_automation_step_unq'
            );
        });
    }

    public function down(): void
    {
        // Collapse back to one row per (message, automation), keeping the
        // earliest of each group, or the narrower unique index cannot be
        // recreated.
        $duplicates = \Illuminate\Support\Facades\DB::table('whatsapp_reply_automation_logs')
            ->select('whatsapp_message_id', 'whatsapp_reply_automation_id')
            ->groupBy('whatsapp_message_id', 'whatsapp_reply_automation_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $pair) {
            $keep = \Illuminate\Support\Facades\DB::table('whatsapp_reply_automation_logs')
                ->where('whatsapp_message_id', $pair->whatsapp_message_id)
                ->where('whatsapp_reply_automation_id', $pair->whatsapp_reply_automation_id)
                ->min('id');

            \Illuminate\Support\Facades\DB::table('whatsapp_reply_automation_logs')
                ->where('whatsapp_message_id', $pair->whatsapp_message_id)
                ->where('whatsapp_reply_automation_id', $pair->whatsapp_reply_automation_id)
                ->where('id', '!=', $keep)
                ->delete();
        }

        Schema::table('whatsapp_reply_automation_logs', function (Blueprint $table) {
            $table->dropUnique('wa_reply_logs_msg_automation_step_unq');
            $table->unique(['whatsapp_message_id', 'whatsapp_reply_automation_id'], 'wa_reply_logs_msg_automation_unq');
        });

        Schema::table('whatsapp_reply_automation_logs', function (Blueprint $table) {
            $table->dropColumn('whatsapp_reply_rule_step_id');
        });
    }
};
