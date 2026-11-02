<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The pipeline/stage scope added just before this (pipeline_id, stage_ids) only
 * ever pointed at a sales Pipeline. A reply can just as easily come from an
 * unconverted data-source contact — one with no lead_id at all, only a
 * datasource_stage_id — so the scope needs to say which kind of pipeline
 * pipeline_id refers to, exactly like StageChangeRule.trigger_pipeline_type does.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_reply_automations', function (Blueprint $table) {
            $table->string('pipeline_type')->nullable()->after('trigger_template_id');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_reply_automations', function (Blueprint $table) {
            $table->dropColumn('pipeline_type');
        });
    }
};
