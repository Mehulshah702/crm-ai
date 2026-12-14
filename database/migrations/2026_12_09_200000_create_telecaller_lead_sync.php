<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pushing a company's leads to Telecaller (app/CallFollowups/Telecaller/LeadPusher): one row per lead that has to
 * reach Telecaller, kept small so the same lead changing three times is sent once. Same idea as telecaller_followup_sync.
 *
 * telecaller_lead_sync.stage_id is the stage Telecaller last heard of: a lead's status is only sent when the stage
 * changed since then, so a status a representative chose in Telecaller is not undone by an unrelated edit here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telecaller_lead_sync', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->index();
            $table->unsignedBigInteger('lead_id')->unique();
            $table->string('status', 10)->default('dirty');      // dirty | sent | failed | skipped
            $table->string('payload_hash', 40)->nullable();       // of what Telecaller last accepted
            $table->unsignedBigInteger('stage_id')->nullable();   // the stage Telecaller last got
            $table->unsignedBigInteger('telecaller_lead_id')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'next_attempt_at'], 'tls_status_due');
        });

        if (Schema::hasTable('telecaller_settings')) {
            Schema::table('telecaller_settings', function (Blueprint $table) {
                // Per company: send this company's pipeline leads to Telecaller. Off until the owner switches it on.
                if (! Schema::hasColumn('telecaller_settings', 'push_leads')) {
                    $table->boolean('push_leads')->default(false)->after('push_followups');
                }
                // {"lowercase stage name": "new|contacted|interested|follow_up|converted|lost|keep"}; null = the built-in defaults.
                if (! Schema::hasColumn('telecaller_settings', 'lead_status_map')) {
                    $table->json('lead_status_map')->nullable()->after('stage_rules');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('telecaller_lead_sync');
        foreach (['push_leads', 'lead_status_map'] as $column) {
            if (Schema::hasColumn('telecaller_settings', $column)) {
                Schema::table('telecaller_settings', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
