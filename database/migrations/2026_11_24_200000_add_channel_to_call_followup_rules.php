<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Auto follow-up rules get a channel: "call" (what they always were) or "whatsapp" (ask a rep to send a WhatsApp message,
 * with the text to send in `message`). Existing rules stay calls.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_followup_rules', function (Blueprint $table) {
            $table->string('channel', 20)->default('call')->after('trigger');
            $table->text('message')->nullable()->after('title');
        });
    }

    public function down(): void
    {
        Schema::table('call_followup_rules', function (Blueprint $table) {
            $table->dropColumn(['channel', 'message']);
        });
    }
};
