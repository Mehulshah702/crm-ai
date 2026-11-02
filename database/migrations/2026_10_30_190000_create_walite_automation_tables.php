<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** WhatsApp Lite: message templates, Salesbot and broadcasts (Kommo-style). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('walite_templates', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('admin_id')->index();
            $t->string('name', 120);
            $t->string('category', 40)->nullable();
            $t->text('body')->nullable();
            $t->string('media_path')->nullable();
            $t->string('media_mime', 100)->nullable();
            $t->string('media_name')->nullable();
            $t->unsignedInteger('used_count')->default(0);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        Schema::create('walite_bots', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('admin_id')->index();
            $t->string('name', 120);
            $t->boolean('is_active')->default(false);
            $t->string('trigger', 20);                 // first_message | keyword | any_message | stage | manual
            $t->json('trigger_config')->nullable();    // keywords, match, stage_ids, cooldown_hours
            $t->json('account_ids')->nullable();       // null = every number
            $t->json('steps');
            $t->boolean('stop_on_human_reply')->default(true);
            $t->unsignedInteger('runs_count')->default(0);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        Schema::create('walite_bot_runs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('bot_id')->index();
            $t->unsignedBigInteger('admin_id');
            $t->unsignedBigInteger('account_id');
            $t->unsignedBigInteger('chat_id')->nullable()->index();
            $t->unsignedBigInteger('lead_id')->nullable()->index();
            $t->string('phone', 32);
            $t->unsignedInteger('step')->default(0);
            $t->string('status', 20)->default('running');   // running | waiting_reply | waiting_time | done | stopped | failed
            $t->timestamp('resume_at')->nullable()->index();
            $t->json('log')->nullable();
            $t->string('last_error')->nullable();
            $t->timestamps();
            $t->index(['status', 'resume_at']);
        });

        Schema::create('walite_broadcasts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('admin_id')->index();
            $t->unsignedBigInteger('account_id');
            $t->string('name', 120);
            $t->unsignedBigInteger('template_id')->nullable();
            $t->text('body')->nullable();
            $t->string('media_path')->nullable();
            $t->string('media_mime', 100)->nullable();
            $t->string('media_name')->nullable();
            $t->unsignedBigInteger('pipeline_id')->nullable();
            $t->json('filters')->nullable();
            $t->string('status', 20)->default('draft');   // draft | scheduled | sending | paused | done | cancelled
            $t->timestamp('scheduled_at')->nullable();
            $t->unsignedSmallInteger('per_minute')->default(4);
            $t->unsignedSmallInteger('daily_cap')->default(150);
            $t->unsignedInteger('total')->default(0);
            $t->unsignedInteger('sent')->default(0);
            $t->unsignedInteger('failed')->default(0);
            $t->unsignedInteger('replied')->default(0);
            $t->string('last_error')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        Schema::create('walite_broadcast_recipients', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('broadcast_id')->index();
            $t->unsignedBigInteger('lead_id')->nullable();
            $t->string('phone', 32);
            $t->string('name')->nullable();
            $t->string('status', 12)->default('pending');   // pending | sent | failed | skipped
            $t->unsignedBigInteger('message_id')->nullable();
            $t->string('error')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('replied_at')->nullable();
            $t->timestamps();
            $t->index(['broadcast_id', 'status']);
            $t->unique(['broadcast_id', 'phone']);
        });

        Schema::table('walite_messages', function (Blueprint $t) {
            $t->string('automation', 40)->nullable()->after('sent_by_user_id');   // "bot:3" / "broadcast:5"
        });
    }

    public function down(): void
    {
        Schema::table('walite_messages', fn (Blueprint $t) => $t->dropColumn('automation'));
        foreach (['walite_broadcast_recipients', 'walite_broadcasts', 'walite_bot_runs', 'walite_bots', 'walite_templates'] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
};
