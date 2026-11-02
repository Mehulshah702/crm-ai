<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pipleline_stages', function (Blueprint $table) {
            $table->foreignId('master_stage_id')
                ->nullable()
                ->after('pipeline_id')
                ->constrained('pipleline_stages')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pipleline_stages', function (Blueprint $table) {
            $table->dropForeign(['master_stage_id']);
            $table->dropColumn('master_stage_id');
        });
    }
};
