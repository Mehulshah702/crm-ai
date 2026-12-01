<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each built-in auto follow-up rule (app/CallFollowups/Services/BuiltInRules.php) becomes a per-company switch, OFF by default:
 *
 *   builtin_new_lead_call           "Built-in: new lead - call"
 *   builtin_new_lead_whatsapp       "Built-in: new lead - WhatsApp"
 *   builtin_call_not_answered_retry "Built-in: call not answered - retry"
 *
 * Every company starts with all three off, so the built-in rule rows already written are paused here. A company switches one on
 * with the MCP tool update_builtin_followup_rules. Manual follow-ups and rules written by hand (not is_system) are not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_followup_settings', function (Blueprint $table) {
            $table->boolean('builtin_new_lead_call')->default(false)->after('per_run_cap');
            $table->boolean('builtin_new_lead_whatsapp')->default(false)->after('builtin_new_lead_call');
            $table->boolean('builtin_call_not_answered_retry')->default(false)->after('builtin_new_lead_whatsapp');
        });

        DB::table('call_followup_rules')->where('is_system', true)->update(['is_active' => false, 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('call_followup_settings', function (Blueprint $table) {
            $table->dropColumn(['builtin_new_lead_call', 'builtin_new_lead_whatsapp', 'builtin_call_not_answered_retry']);
        });
    }
};
