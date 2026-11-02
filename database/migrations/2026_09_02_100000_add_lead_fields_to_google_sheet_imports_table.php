<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optionally create a Lead (in a chosen Pipeline + Stage) alongside every
     * contact a connected sheet imports or syncs in — same effect as the
     * "Lead Information" block on the manual Add Contact form, just applied
     * to every row instead of one contact at a time.
     */
    public function up(): void
    {
        Schema::table('google_sheet_imports', function (Blueprint $table) {
            $table->boolean('create_lead')->default(false)->after('tags');
            $table->unsignedBigInteger('lead_pipeline_id')->nullable()->after('create_lead');
            $table->unsignedBigInteger('lead_stage_id')->nullable()->after('lead_pipeline_id');

            $table->foreign('lead_pipeline_id')->references('id')->on('pipelines')->nullOnDelete();
            $table->foreign('lead_stage_id')->references('id')->on('pipleline_stages')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('google_sheet_imports', function (Blueprint $table) {
            $table->dropForeign(['lead_pipeline_id']);
            $table->dropForeign(['lead_stage_id']);
            $table->dropColumn(['create_lead', 'lead_pipeline_id', 'lead_stage_id']);
        });
    }
};
