<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Data Source leads work like normal leads.
 *
 * Every Data Source pipeline gets a hidden "mirror" pipeline (and one mirror
 * stage per Data Source stage). A Data Source contact that is opened gets a
 * real lead in that mirror pipeline, so it has the full lead panel: timeline,
 * notes, WhatsApp, reminders, orders, reports, calls. Converting the contact
 * later moves that same lead into the chosen sales pipeline, history and all.
 *
 * Mirror pipelines are hidden from every pipeline list (Pipeline global scope)
 * and their leads from every lead list (Lead global scope).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pipelines', 'datasource_pipeline_id')) {
            Schema::table('pipelines', function (Blueprint $table) {
                $table->unsignedBigInteger('datasource_pipeline_id')->nullable()->index()->after('is_master');
            });
        }
        if (! Schema::hasColumn('pipleline_stages', 'datasource_stage_id')) {
            Schema::table('pipleline_stages', function (Blueprint $table) {
                $table->unsignedBigInteger('datasource_stage_id')->nullable()->index()->after('master_stage_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pipleline_stages', 'datasource_stage_id')) {
            Schema::table('pipleline_stages', function (Blueprint $table) {
                $table->dropColumn('datasource_stage_id');
            });
        }
        if (Schema::hasColumn('pipelines', 'datasource_pipeline_id')) {
            Schema::table('pipelines', function (Blueprint $table) {
                $table->dropColumn('datasource_pipeline_id');
            });
        }
    }
};
