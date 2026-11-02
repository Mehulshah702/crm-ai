<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v5: WhatsApp groups in WhatsApp Lite, and shared leads.
 * Groups are private until a member shares them: only then are their messages stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('walite_groups')) {
            Schema::create('walite_groups', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('admin_id')->index();
                $t->string('jid', 64);
                $t->string('subject', 255)->default('');
                $t->text('description')->nullable();
                $t->unsignedInteger('size')->default(0);
                $t->boolean('announce')->default(false);          // only group admins can post
                $t->unsignedBigInteger('lead_id')->nullable()->index();
                $t->unsignedBigInteger('posting_account_id')->nullable();   // company number that posts for members without their own
                $t->boolean('download_media')->default(true);
                $t->timestamp('last_message_at')->nullable();
                $t->string('last_preview', 255)->nullable();
                $t->timestamp('meta_at')->nullable();
                $t->timestamps();
                $t->unique(['admin_id', 'jid']);
            });
        }
        if (! Schema::hasTable('walite_group_accounts')) {
            Schema::create('walite_group_accounts', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('group_id');
                $t->unsignedBigInteger('account_id')->index();
                $t->boolean('is_member')->default(true);
                $t->boolean('shared')->default(false);
                $t->unsignedBigInteger('shared_by')->nullable();
                $t->timestamp('shared_at')->nullable();
                $t->timestamps();
                $t->unique(['group_id', 'account_id']);
            });
        }
        if (! Schema::hasTable('walite_group_members')) {
            Schema::create('walite_group_members', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('group_id');
                $t->string('jid', 80);
                $t->string('phone', 32)->nullable();
                $t->string('phone_key', 16)->nullable()->index();
                $t->string('name', 190)->nullable();
                $t->string('admin', 20)->nullable();              // admin / superadmin
                $t->unsignedBigInteger('user_id')->nullable();    // CRM user whose number this is
                $t->unsignedBigInteger('lead_id')->nullable();    // lead whose contact has this number
                $t->timestamps();
                $t->unique(['group_id', 'jid']);
            });
        }
        if (! Schema::hasTable('walite_group_messages')) {
            Schema::create('walite_group_messages', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('group_id');
                $t->string('wa_message_id', 100);
                $t->unsignedBigInteger('account_id')->nullable();  // number it came in on / went out from
                $t->string('sender_jid', 80)->nullable();
                $t->string('sender_phone', 32)->nullable();
                $t->string('sender_name', 190)->nullable();
                $t->boolean('from_me')->default(false);
                $t->unsignedBigInteger('sent_by_user_id')->nullable();
                $t->string('type', 20)->default('text');
                $t->text('body')->nullable();
                $t->string('media_mime', 120)->nullable();
                $t->string('media_name', 255)->nullable();
                $t->unsignedBigInteger('media_size')->nullable();
                $t->string('media_path', 255)->nullable();
                $t->boolean('media_pending')->default(false);
                $t->string('status', 20)->nullable();
                $t->boolean('is_history')->default(false);
                $t->timestamp('sent_at')->nullable();
                $t->timestamps();
                $t->unique(['group_id', 'wa_message_id']);
                $t->index(['group_id', 'sent_at']);
            });
        }
        if (! Schema::hasTable('walite_group_reads')) {
            Schema::create('walite_group_reads', function (Blueprint $t) {
                $t->unsignedBigInteger('group_id');
                $t->unsignedBigInteger('user_id');
                $t->timestamp('read_at')->nullable();
                $t->primary(['group_id', 'user_id']);
            });
        }
        if (! Schema::hasTable('setu_lead_shares')) {
            Schema::create('setu_lead_shares', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('admin_id')->index();
                $t->unsignedBigInteger('lead_id');
                $t->unsignedBigInteger('user_id')->index();
                $t->unsignedBigInteger('pipeline_id')->nullable();
                $t->unsignedBigInteger('stage_id')->nullable();
                $t->string('source', 20)->default('manual');     // group / manual
                $t->unsignedBigInteger('group_id')->nullable();
                $t->unsignedBigInteger('shared_by')->nullable();
                $t->timestamps();
                $t->unique(['lead_id', 'user_id']);
                $t->index(['user_id', 'pipeline_id']);
            });
        }

        // New permissions (Users → Roles)
        if (class_exists(\App\SetuPro\Services\Perm::class)) {
            try { \App\SetuPro\Services\Perm::seedDefaults(['whatsapp_lite.groups', 'whatsapp_lite.groups_manage', 'lead_shares.manage']); } catch (\Throwable $e) { /* spatie tables missing */ }
        }
    }

    public function down(): void
    {
        foreach (['setu_lead_shares', 'walite_group_reads', 'walite_group_messages', 'walite_group_members', 'walite_group_accounts', 'walite_groups'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
