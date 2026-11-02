<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per inbound reply the automation engine considered — including the
 * ones it decided not to answer.
 *
 * Two jobs:
 *   - Dedupe. whatsapp_message_id is unique, so a webhook retry (or a second
 *     pass over the same reply) can never send the customer a second answer.
 *   - Audit + training data. "What did they say, which branch matched, what did
 *     we send" is what makes the keyword rules tunable, and is exactly the
 *     history the AI resolver will need once it is connected.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_reply_automation_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->unsignedBigInteger('whatsapp_reply_automation_id')->nullable();
            $table->unsignedBigInteger('whatsapp_reply_rule_id')->nullable();

            // The inbound whatsapp_messages row that triggered this decision.
            $table->unsignedBigInteger('whatsapp_message_id')->unique();

            $table->unsignedBigInteger('lead_id')->nullable();
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->string('phone')->nullable();
            $table->text('inbound_body')->nullable();

            // Which resolver picked the answer.
            $table->enum('matched_by', ['keyword', 'fallback', 'ai', 'none'])->default('none');
            $table->string('action_type')->nullable();

            $table->enum('status', ['queued', 'sent', 'failed', 'skipped'])->default('queued');
            // Why nothing was sent: no_match, cooldown, cap_reached, session_closed, …
            $table->string('reason')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['admin_id', 'created_at']);
            $table->index(['whatsapp_reply_automation_id', 'created_at'], 'wa_reply_logs_automation_created_idx');
            $table->index(['phone', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_reply_automation_logs');
    }
};
