<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Messenger tab (Setu-SMS inside the lead panel):
 *  - sms_templates.ai_hint: "use this when…", in the user's own words. The AI auto-reply only ever PICKS one of the templates that use the
 *    provider "Setu-SMS (employee phones)"; this hint tells it which one fits which question.
 *  - setusms_ai_settings: one row per company: may the AI draft, may it answer by itself, and its limits. Auto-reply is OFF until someone turns it on.
 *  - setusms_inbound_events: every customer SMS Setu-SMS announced, once (unique per message: a retried call is dropped) and what the AI did with
 *    it. Also the count behind "at most N automatic answers per customer per day".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sms_templates', 'ai_hint')) {
            Schema::table('sms_templates', function (Blueprint $t) {
                $t->string('ai_hint', 300)->nullable()->after('message');
            });
        }

        if (! Schema::hasTable('setusms_ai_settings')) {
            Schema::create('setusms_ai_settings', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('admin_id')->unique();
                $t->boolean('draft_enabled')->default(true);                 // the "AI draft" button in the Messenger tab
                $t->boolean('auto_reply')->default(false);                   // answer a customer's text by itself with one of the AI-sendable templates
                $t->unsignedTinyInteger('auto_max_per_day')->default(2);     // per customer, in 24 hours
                $t->unsignedSmallInteger('auto_delay_seconds')->default(45); // wait, so a person who is already typing can answer first
                $t->unsignedSmallInteger('human_cooldown_minutes')->default(30); // no automatic answer within this time of a person's own SMS
                $t->text('instructions')->nullable();                        // business instructions for the AI, like a WhatsApp automation's
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('setusms_inbound_events')) {
            Schema::create('setusms_inbound_events', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('admin_id');
                $t->unsignedBigInteger('lead_id')->nullable();
                $t->unsignedBigInteger('sms_message_id');                    // the incoming SMS, in Setu-SMS's sms_messages
                $t->string('phone', 32)->nullable();
                $t->string('ai_outcome', 40)->nullable();                    // sent | drafted_off | skipped:<why> | failed | pending
                $t->string('ai_detail', 250)->nullable();
                $t->unsignedBigInteger('ai_template_id')->nullable();
                $t->unsignedBigInteger('ai_sms_id')->nullable();             // the answer's id in Setu-SMS
                $t->timestamps();
                $t->unique(['admin_id', 'sms_message_id'], 'setusms_events_msg_unique');
                $t->index(['lead_id', 'ai_outcome', 'created_at'], 'setusms_events_cap_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('setusms_inbound_events');
        Schema::dropIfExists('setusms_ai_settings');
        if (Schema::hasColumn('sms_templates', 'ai_hint')) {
            Schema::table('sms_templates', fn (Blueprint $t) => $t->dropColumn('ai_hint'));
        }
    }
};
