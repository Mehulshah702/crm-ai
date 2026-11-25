<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Auto call follow-ups (app/CallFollowups): who a follow-up is for and where it came from.
 *
 *  - source:        null = a stage ladder or an older row; rule | rule_retry = made by an "Auto call follow-ups" rule
 *                   (a retry survives a stage change); telecaller = a scheduled call that came from the Telecaller app.
 *  - rule_id:       the rule that made it.
 *  - attempt_no:    1 for the first call, 2+ for retries after "no answer".
 *  - assigned_to:   the representative who should call. Until now the owner was only ever the lead's owner.
 *  - assigned_by:   auto (picked by the assignment engine) | owner (the lead's owner) | manager (changed by a person).
 *  - assign_reason: one plain line saying why this person, shown in SetuCRM and in Telecaller.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('followups', function (Blueprint $table) {
            $table->string('source', 20)->nullable()->after('is_manual');
            $table->unsignedBigInteger('rule_id')->nullable()->after('source');
            $table->unsignedTinyInteger('attempt_no')->nullable()->after('rule_id');
            $table->unsignedBigInteger('assigned_to')->nullable()->after('attempt_no');
            $table->string('assigned_by', 10)->nullable()->after('assigned_to');
            $table->string('assign_reason')->nullable()->after('assigned_by');

            $table->foreign('assigned_to', 'followups_assigned_to_fk')->references('id')->on('users')->nullOnDelete();
            $table->index(['assigned_to', 'status', 'followup_date'], 'followups_assignee_idx');
            $table->index(['lead_id', 'source', 'status'], 'followups_lead_source_idx');
        });
    }

    public function down(): void
    {
        Schema::table('followups', function (Blueprint $table) {
            $table->dropForeign('followups_assigned_to_fk');
            $table->dropIndex('followups_assignee_idx');
            $table->dropIndex('followups_lead_source_idx');
            $table->dropColumn(['source', 'rule_id', 'attempt_no', 'assigned_to', 'assigned_by', 'assign_reason']);
        });
    }
};
