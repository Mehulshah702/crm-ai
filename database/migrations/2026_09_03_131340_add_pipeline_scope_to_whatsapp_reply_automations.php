<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Scopes a reply automation to leads in one pipeline and, optionally, a subset
 * of its stages — so "we sell three product lines through three pipelines" can
 * have a reply automation per pipeline instead of one that answers everyone.
 *
 * Both null (the default) means "every lead, and even a reply we cannot tie to
 * a lead at all" — the automation's original, unscoped behaviour.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_reply_automations', function (Blueprint $table) {
            $table->unsignedBigInteger('pipeline_id')->nullable()->after('trigger_template_id');
            // A subset of that pipeline's stages; empty/null means every stage
            // in it. Stored as JSON rather than a pivot table — nothing else
            // ever needs to query "which automations target stage X".
            $table->json('stage_ids')->nullable()->after('pipeline_id');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_reply_automations', function (Blueprint $table) {
            $table->dropColumn(['pipeline_id', 'stage_ids']);
        });
    }
};
