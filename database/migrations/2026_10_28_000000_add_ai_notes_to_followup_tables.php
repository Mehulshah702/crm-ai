<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AI Notes: instructions for the AI working a follow-up, kept apart from the
 * description (the message template the lead sees). Written on a call or
 * WhatsApp follow-up step, and copied onto every follow-up made from it so the
 * AI reads them on the follow-up itself.
 */
return new class extends Migration
{
    private array $tables = ['call_followup_template_items', 'whatsapp_followup_template_items', 'followups'];

    public function up(): void
    {
        foreach ($this->tables as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                if (!Schema::hasColumn($name, 'ai_notes')) {
                    $table->longText('ai_notes')->nullable()->after('description');
                }
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                if (Schema::hasColumn($name, 'ai_notes')) {
                    $table->dropColumn('ai_notes');
                }
            });
        }
    }
};
