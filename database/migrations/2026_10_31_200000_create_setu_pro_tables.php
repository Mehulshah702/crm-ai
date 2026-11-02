<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Setu Pro: activity order, duplicate control, calls, API tokens, AI chat history. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('leads', 'last_activity_at')) {
            Schema::table('leads', function (Blueprint $t) {
                $t->timestamp('last_activity_at')->nullable()->after('updated_at');
                $t->index(['stage_id', 'last_activity_at'], 'leads_stage_activity_idx');
            });
            // start from the newest timeline row of each lead
            DB::statement('UPDATE leads l SET last_activity_at = (SELECT MAX(h.created_at) FROM lead_histories h WHERE h.lead_id = l.id)');
            DB::statement('UPDATE leads SET last_activity_at = created_at WHERE last_activity_at IS NULL');
        }

        if (! Schema::hasTable('setu_lead_touches')) {
            // who has been in contact with a lead, on which channel (duplicate control)
            Schema::create('setu_lead_touches', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('admin_id')->index();
                $t->unsignedBigInteger('lead_id');
                $t->unsignedBigInteger('user_id');
                $t->string('channel', 30);
                $t->string('preview', 255)->nullable();
                $t->timestamp('last_at');
                $t->timestamp('alerted_at')->nullable();
                $t->timestamps();
                $t->unique(['lead_id', 'user_id', 'channel']);
            });
        }

        if (! Schema::hasTable('setu_lead_requests')) {
            Schema::create('setu_lead_requests', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('admin_id')->index();
                $t->unsignedBigInteger('lead_id')->index();
                $t->unsignedBigInteger('requester_id');
                $t->unsignedBigInteger('owner_id')->nullable();
                $t->string('reason', 500)->nullable();
                $t->string('status', 12)->default('pending');   // pending, approved, declined, cancelled
                $t->unsignedBigInteger('decided_by')->nullable();
                $t->timestamp('decided_at')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('setu_calls')) {
            Schema::create('setu_calls', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('admin_id')->index();
                $t->unsignedBigInteger('lead_id')->nullable()->index();
                $t->unsignedBigInteger('user_id')->nullable()->index();
                $t->string('external_id', 120)->nullable();
                $t->string('direction', 10);                  // in, out
                $t->string('status', 20)->default('answered'); // answered, missed, rejected, busy, failed
                $t->string('phone', 30);
                $t->timestamp('started_at')->nullable();
                $t->unsignedInteger('duration_sec')->default(0);
                $t->string('recording_path')->nullable();
                $t->string('recording_mime', 80)->nullable();
                $t->longText('transcript')->nullable();
                $t->text('summary')->nullable();
                $t->json('ai')->nullable();                    // sentiment, requirements, actions[]
                $t->string('ai_status', 20)->default('none');  // none, pending, done, failed, off
                $t->string('ai_error', 500)->nullable();
                $t->boolean('created_lead')->default(false);
                $t->boolean('is_test')->default(false);
                $t->timestamps();
                $t->unique(['admin_id', 'external_id']);
            });
        }

        if (! Schema::hasTable('setu_api_tokens')) {
            Schema::create('setu_api_tokens', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('admin_id')->index();
                $t->unsignedBigInteger('user_id')->index();
                $t->string('name', 80);
                $t->string('token_hash', 64)->unique();
                $t->string('hint', 12);
                $t->timestamp('last_used_at')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('setu_call_routes')) {
            // where a new caller becomes a lead, per employee
            Schema::create('setu_call_routes', function (Blueprint $t) {
                $t->unsignedBigInteger('user_id')->primary();
                $t->unsignedBigInteger('admin_id')->index();
                $t->unsignedBigInteger('pipeline_id');
                $t->unsignedBigInteger('stage_id');
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('setu_ai_messages')) {
            Schema::create('setu_ai_messages', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('admin_id')->index();
                $t->unsignedBigInteger('user_id')->index();
                $t->unsignedBigInteger('lead_id')->nullable();
                $t->string('role', 12);                      // user, assistant
                $t->longText('content');
                $t->json('actions')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach (['setu_ai_messages', 'setu_call_routes', 'setu_api_tokens', 'setu_calls', 'setu_lead_requests', 'setu_lead_touches'] as $t) {
            Schema::dropIfExists($t);
        }
        if (Schema::hasColumn('leads', 'last_activity_at')) {
            Schema::table('leads', function (Blueprint $t) {
                $t->dropIndex('leads_stage_activity_idx');
                $t->dropColumn('last_activity_at');
            });
        }
    }
};
