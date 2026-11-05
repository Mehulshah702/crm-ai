<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Telecaller full sync (app/Telecaller): the events Telecaller posts, each Telecaller call as it
 * was last received, which SetuCRM lead / follow-up / note each Telecaller record became, and
 * each workspace's settings (pipeline for new leads, outcome → stage rules).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telecaller_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('admin_id')->unique();
            $t->boolean('enabled')->default(true);
            $t->unsignedBigInteger('pipeline_id')->nullable();      // null: the caller's own pipeline
            $t->unsignedBigInteger('new_lead_stage_id')->nullable(); // null: the pipeline's first stage
            $t->unsignedBigInteger('default_assignee_id')->nullable();
            $t->json('stage_rules')->nullable();                     // {"outcome:interested": {"stage_id": 4, "forward_only": true}, …}
            $t->timestamps();
        });

        Schema::create('telecaller_events', function (Blueprint $t) {
            $t->id();
            $t->string('event_id', 100)->unique();
            $t->string('event', 40);
            $t->string('company_code', 100)->nullable();
            $t->string('company_name', 190)->nullable();
            $t->unsignedBigInteger('admin_id')->nullable()->index();
            $t->unsignedBigInteger('lead_id')->nullable();
            $t->string('status', 20);                                // processed | ignored | failed
            $t->string('message', 500)->nullable();
            $t->unsignedSmallInteger('attempt')->default(1);
            $t->json('changes')->nullable();
            $t->timestamp('received_at')->nullable();
            $t->timestamps();
        });

        Schema::create('telecaller_calls', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('telecaller_call_id')->unique();
            $t->unsignedBigInteger('admin_id')->index();
            $t->unsignedBigInteger('lead_id')->nullable()->index();
            $t->unsignedBigInteger('lead_history_id')->nullable()->index();
            $t->unsignedBigInteger('call_report_id')->nullable();
            $t->string('customer_number', 20)->nullable()->index();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('remote_updated_at')->nullable();
            $t->longText('payload')->nullable();                    // the whole call, with the transcript
            $t->timestamps();
        });

        Schema::create('telecaller_links', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 20);                                  // lead | task | note | lead_note | lead_followup
            $t->unsignedBigInteger('external_id');                   // Telecaller's id
            $t->unsignedBigInteger('admin_id');
            $t->unsignedBigInteger('lead_id')->nullable()->index();
            $t->unsignedBigInteger('followup_id')->nullable();
            $t->unsignedBigInteger('note_id')->nullable();
            $t->timestamp('remote_updated_at')->nullable();
            $t->timestamps();
            $t->unique(['kind', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telecaller_links');
        Schema::dropIfExists('telecaller_calls');
        Schema::dropIfExists('telecaller_events');
        Schema::dropIfExists('telecaller_settings');
    }
};
