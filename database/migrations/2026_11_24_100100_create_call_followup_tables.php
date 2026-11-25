<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Auto call follow-ups (app/CallFollowups): the rules, the company's assignment settings,
 * customers pinned to a representative, and the log of every decision the planner makes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_followup_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->index();
            $table->string('name', 120);
            // lead_created | lead_assigned | stage_entered | call_not_answered | lead_idle
            $table->string('trigger', 24);
            $table->boolean('is_active')->default(false);
            // A new rule only writes to the log until its owner switches this off.
            $table->boolean('dry_run')->default(true);
            // Leads created before this moment are never picked up by a lead_created rule (bulk-import guard).
            $table->timestamp('activated_at')->nullable();

            // Filters: empty = any.
            $table->unsignedBigInteger('pipeline_id')->nullable();
            $table->unsignedBigInteger('stage_id')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->json('priorities')->nullable();

            $table->unsignedInteger('delay_minutes')->default(5);
            $table->boolean('business_hours')->default(true);
            // call_not_answered: total calls allowed (the first one included) and the wait between them.
            $table->unsignedTinyInteger('max_attempts')->default(3);
            $table->unsignedInteger('retry_delay_minutes')->default(120);
            // lead_idle: days without any activity on the lead.
            $table->unsignedSmallInteger('idle_days')->nullable();

            $table->string('title')->default('Call {{name}}');
            $table->string('priority', 12)->default('medium');
            // At most this many automatic follow-ups per lead per day.
            $table->unsignedTinyInteger('daily_cap')->default(3);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['admin_id', 'is_active', 'trigger'], 'cfr_admin_active_trigger');
        });

        Schema::create('call_followup_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->unique();

            // Business hours, in the app timezone. work_days = ISO weekdays, 1 Monday … 7 Sunday.
            $table->string('hours_start', 5)->default('09:00');
            $table->string('hours_end', 5)->default('19:00');
            $table->json('work_days')->nullable();

            // Assignment.
            $table->boolean('assign_enabled')->default(true);
            $table->boolean('use_history')->default(true);
            $table->unsignedSmallInteger('history_days')->default(180);
            // A lead with no owner gets the person the follow-up is assigned to as its owner.
            $table->boolean('move_lead')->default(true);
            // Most open follow-ups (due today or overdue) one representative should hold.
            $table->unsignedSmallInteger('rep_cap')->default(40);
            $table->json('weights')->nullable();   // performance, workload, availability, fairness
            $table->json('away_user_ids')->nullable();

            // Bulk-import guard: most leads one run of the planner handles.
            $table->unsignedSmallInteger('per_run_cap')->default(30);
            $table->timestamps();
        });

        Schema::create('call_followup_pins', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->index();
            $table->unsignedBigInteger('contact_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['admin_id', 'contact_id'], 'cfp_admin_contact');
        });

        Schema::create('call_followup_plan_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->index();
            $table->unsignedBigInteger('rule_id')->nullable();
            $table->unsignedBigInteger('lead_id');
            $table->unsignedBigInteger('followup_id')->nullable();
            $table->string('trigger', 24);
            // One row per (rule, lead, key) claims the decision, so it is made once. NULL = informational only.
            $table->string('trigger_key', 120)->nullable();
            $table->string('outcome', 12);          // created | dry_run | skipped
            $table->string('reason')->nullable();
            $table->unsignedBigInteger('assignee_id')->nullable();
            $table->json('details')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['rule_id', 'lead_id', 'trigger_key'], 'cfl_rule_lead_key');
            $table->index(['admin_id', 'id'], 'cfl_admin_id');
            $table->index(['lead_id', 'created_at'], 'cfl_lead_time');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_followup_plan_log');
        Schema::dropIfExists('call_followup_pins');
        Schema::dropIfExists('call_followup_settings');
        Schema::dropIfExists('call_followup_rules');
    }
};
