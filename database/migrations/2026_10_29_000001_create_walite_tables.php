<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('walite_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->index();                 // company, as everywhere in SetuCRM
            $table->string('name');
            $table->unsignedBigInteger('user_id')->nullable()->index();       // employee who owns this number
            $table->unsignedBigInteger('pipeline_id')->nullable()->index();   // pipeline for this employee's leads
            $table->unsignedBigInteger('new_lead_stage_id')->nullable();
            $table->string('session_key', 64)->nullable()->unique();          // id used in the gateway
            $table->string('phone', 32)->nullable();
            $table->string('wa_name')->nullable();
            $table->string('status', 32)->default('idle');
            $table->boolean('is_active')->default(true);
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('walite_chats', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('account_id')->index();
            $table->string('jid', 128);
            $table->string('phone', 32)->nullable()->index();
            $table->string('phone_key', 16)->nullable()->index();             // last N digits, for matching
            $table->string('name')->nullable();
            $table->unsignedBigInteger('lead_id')->nullable()->index();
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->unsignedInteger('unread_count')->default(0);
            $table->timestamp('last_message_at')->nullable()->index();
            $table->string('last_message_preview', 255)->nullable();
            $table->timestamps();
            $table->unique(['account_id', 'jid']);
        });

        Schema::create('walite_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('chat_id')->index();
            $table->string('wa_message_id', 128);
            $table->boolean('from_me')->default(false);
            $table->string('type', 20)->default('text');
            $table->text('body')->nullable();
            $table->string('media_path')->nullable();
            $table->string('media_mime', 100)->nullable();
            $table->string('media_name')->nullable();
            $table->unsignedBigInteger('media_size')->nullable();
            $table->string('status', 20)->nullable();
            $table->unsignedBigInteger('sent_by_user_id')->nullable();         // null = sent from the phone
            $table->boolean('is_history')->default(false);
            $table->timestamp('sent_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['account_id', 'wa_message_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('walite_messages');
        Schema::dropIfExists('walite_chats');
        Schema::dropIfExists('walite_accounts');
    }
};
