<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Social lead channels: connected pages / ad accounts, DM threads and messages, and form leads. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('admin_id')->index();
            $t->string('provider', 20);                   // facebook | instagram | facebook_leads | linkedin | indiamart
            $t->string('name');
            $t->string('external_id', 191);               // page id / IG account id / ad account id / IndiaMART key label
            $t->string('parent_external_id', 191)->nullable();   // the Facebook page behind an Instagram account
            $t->string('username')->nullable();
            $t->string('avatar_url', 500)->nullable();
            $t->text('access_token')->nullable();          // encrypted
            $t->text('refresh_token')->nullable();         // encrypted
            $t->timestamp('token_expires_at')->nullable();
            $t->json('settings')->nullable();              // pipeline_id, stage_id, user_id, create_leads, form_ids
            $t->string('status', 20)->default('connected');   // connected | error | reconnect | paused
            $t->string('last_error', 500)->nullable();
            $t->timestamp('last_event_at')->nullable();
            $t->timestamp('last_sync_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['provider', 'external_id']);
        });

        Schema::create('social_threads', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('account_id')->index();
            $t->unsignedBigInteger('admin_id')->index();
            $t->string('provider', 20);
            $t->string('external_user_id', 191);           // Messenger PSID / Instagram IGSID
            $t->string('name')->nullable();
            $t->string('username')->nullable();
            $t->string('avatar_url', 500)->nullable();
            $t->unsignedBigInteger('lead_id')->nullable()->index();
            $t->unsignedBigInteger('contact_id')->nullable();
            $t->timestamp('last_message_at')->nullable()->index();
            $t->timestamp('last_inbound_at')->nullable();  // replies are allowed for 24 h after this (Meta policy)
            $t->string('last_preview')->nullable();
            $t->unsignedInteger('unread_count')->default(0);
            $t->timestamps();
            $t->unique(['account_id', 'external_user_id']);
        });

        Schema::create('social_messages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('thread_id')->index();
            $t->unsignedBigInteger('account_id');
            $t->string('external_id', 191)->nullable();
            $t->boolean('from_me')->default(false);
            $t->text('body')->nullable();
            $t->json('attachments')->nullable();
            $t->string('status', 20)->nullable();
            $t->unsignedBigInteger('sent_by_user_id')->nullable();
            $t->timestamp('sent_at')->nullable()->index();
            $t->timestamps();
            $t->unique(['account_id', 'external_id']);
        });

        Schema::create('social_lead_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('account_id')->index();
            $t->unsignedBigInteger('admin_id');
            $t->string('provider', 20);
            $t->string('external_id', 191);                // leadgen id / LinkedIn response id / IndiaMART query id
            $t->string('form_id', 191)->nullable();
            $t->string('form_name')->nullable();
            $t->json('fields')->nullable();
            $t->unsignedBigInteger('lead_id')->nullable();
            $t->string('status', 20);                      // created | matched | skipped | error
            $t->string('error', 500)->nullable();
            $t->boolean('is_test')->default(false);
            $t->timestamp('received_at')->nullable();
            $t->timestamps();
            $t->unique(['provider', 'external_id']);
        });
    }

    public function down(): void
    {
        foreach (['social_lead_events', 'social_messages', 'social_threads', 'social_accounts'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
