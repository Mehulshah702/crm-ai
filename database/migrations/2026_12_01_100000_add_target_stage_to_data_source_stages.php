<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A Data Source stage can be connected to a stage of a sales pipeline: every
 * contact its webhook or Google Sheet brings in then becomes a lead in that
 * pipeline stage straight away.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_source_stages', function (Blueprint $table) {
            if (! Schema::hasColumn('data_source_stages', 'target_pipeline_id')) {
                $table->unsignedBigInteger('target_pipeline_id')->nullable()->after('source_id');
            }
            if (! Schema::hasColumn('data_source_stages', 'target_stage_id')) {
                $table->unsignedBigInteger('target_stage_id')->nullable()->after('target_pipeline_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('data_source_stages', function (Blueprint $table) {
            foreach (['target_stage_id', 'target_pipeline_id'] as $col) {
                if (Schema::hasColumn('data_source_stages', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
