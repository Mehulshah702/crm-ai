<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-lead AI switch (the "AI" toggle in the lead panel). Off = no AI acts on
 * this lead: no AI WhatsApp auto-replies, no Setu AI call analysis / suggestions /
 * nudges, and MCP-connected AI agents are refused when they try to message or
 * change it. On by default.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('leads', 'ai_enabled')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->boolean('ai_enabled')->default(true)->after('priority');
                $table->timestamp('ai_changed_at')->nullable()->after('ai_enabled');
                $table->unsignedBigInteger('ai_changed_by')->nullable()->after('ai_changed_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('leads', 'ai_enabled')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->dropColumn(['ai_enabled', 'ai_changed_at', 'ai_changed_by']);
            });
        }
    }
};
