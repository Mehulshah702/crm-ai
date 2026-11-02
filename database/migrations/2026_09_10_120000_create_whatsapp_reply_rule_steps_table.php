<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A branch's own answer is instant-or-delayed but singular. This table lets a
 * branch queue a SEQUENCE of further messages after that first answer —
 * "reply now, then follow up in 10 minutes, then again in an hour" — without
 * the customer needing to reply again to advance it. Same shape as
 * stage_change_rule_steps, applied to a keyword match instead of a stage move.
 *
 * No legacy inline-text column here (unlike whatsapp_reply_rules' reply_text):
 * this table starts life pointing straight at the shared message library.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_reply_rule_steps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('whatsapp_reply_rule_id');
            $table->unsignedInteger('sort_order')->default(0);

            $table->enum('action_type', ['template', 'text'])->default('text');
            $table->unsignedBigInteger('reply_template_id')->nullable();
            $table->unsignedBigInteger('reply_message_id')->nullable();
            $table->json('variable_mappings')->nullable();
            $table->string('header_media_type')->nullable();
            $table->text('header_media_url')->nullable();
            $table->string('header_media_name')->nullable();

            // Cumulative from the branch's own delay — see
            // WhatsappReplyAutomationService::queueFollowUpSteps().
            $table->unsignedInteger('delay_value')->nullable();
            $table->enum('delay_unit', ['instant', 'minutes', 'hours', 'days'])->default('instant');

            $table->timestamps();

            $table->index(['whatsapp_reply_rule_id', 'sort_order'], 'wa_reply_rule_steps_rule_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_reply_rule_steps');
    }
};
