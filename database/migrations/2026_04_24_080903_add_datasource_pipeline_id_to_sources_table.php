<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sources', function (Blueprint $table) {
            $table->foreignId('datasource_pipeline_id')->nullable()->after('name')->constrained('data_source_pipelines')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('sources', function (Blueprint $table) {
            $table->dropForeign(['datasource_pipeline_id']);
            $table->dropColumn('datasource_pipeline_id');
        });
    }
};
