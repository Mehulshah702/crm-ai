<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reply Automation: what to send back when a customer answers one of our
 * WhatsApp templates.
 *
 * One row = one conversation branch point ("we sent template X — here is how we
 * answer whatever they say to it"). The branches themselves live in
 * whatsapp_reply_rules; this table holds the trigger, the no-match fallback and
 * the safety limits that stop a chain of automations from talking in a loop.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_reply_automations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->string('name');
            $table->enum('status', ['active', 'draft'])->default('draft');

            // Only WhatsApp today; the column keeps the module open to SMS/email
            // reply handling without a second set of tables.
            $table->string('channel')->default('whatsapp');

            // The template whose replies this automation answers. Null means it
            // catches replies that follow no template of ours — i.e. the customer
            // messaged first, or the send is too old to attribute.
            $table->unsignedBigInteger('trigger_template_id')->nullable();

            // 'keyword' matches the reply against the rules below. 'ai' hands the
            // choice to the AI resolver and falls back to keyword matching until
            // that API is connected.
            $table->enum('match_mode', ['keyword', 'ai'])->default('keyword');
            $table->text('ai_instructions')->nullable();

            // Sent when no rule matches.
            $table->enum('fallback_action', ['none', 'template', 'text'])->default('none');
            $table->unsignedBigInteger('fallback_template_id')->nullable();
            $table->json('fallback_variable_mappings')->nullable();
            $table->string('fallback_header_media_type')->nullable();
            $table->text('fallback_header_media_url')->nullable();
            $table->string('fallback_header_media_name')->nullable();
            $table->text('fallback_text')->nullable();

            // Loop guards. A customer answering our auto-reply can legitimately
            // trigger the next automation in the sequence, so the chain is bounded
            // by time and by count rather than forbidden outright.
            $table->unsignedInteger('cooldown_minutes')->default(0);
            $table->unsignedInteger('max_replies_per_contact')->default(5);

            $table->timestamps();

            $table->index(['admin_id', 'status']);
            $table->index(['admin_id', 'trigger_template_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_reply_automations');
    }
};
