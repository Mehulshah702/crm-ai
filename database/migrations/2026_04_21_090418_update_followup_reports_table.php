<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('followup_reports', function (Blueprint $table) {
            // Adding fields required for Formula Rules logic (counting outcomes per lead)
            $table->foreignId('lead_id')->after('followup_id')->constrained('leads')->cascadeOnDelete();
            $table->string('outcome_type')->after('lead_id')->nullable()->index(); // Stores specific outcome like "Call-Not-interested"

            // Removing columns that are no longer required or replaced by the new automation logic
            // action_type: Removed because outcome_type provides the specific result needed for rules
            // next_followup_date: Removed as rescheduling is now handled directly on the main followups table
            // status_after: Removed as the report itself represents the 'completed' state outcome
            $table->dropColumn(['action_type', 'next_followup_date', 'status_after']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('followup_reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lead_id');
            $table->dropColumn('outcome_type');
            
            $table->enum('action_type', ['note', 'call', 'meeting', 'reschedule', 'close'])->nullable();
            $table->dateTime('next_followup_date')->nullable();
            $table->enum('status_after', ['pending', 'completed', 'closed', 'rescheduled'])->nullable();
        });
    }
};
