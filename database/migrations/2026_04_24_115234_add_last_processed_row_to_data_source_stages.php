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
        Schema::table('data_source_stages', function (Blueprint $table) {
            $table->integer('last_processed_row')->default(1); // 1 is usually the header row
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('data_source_stages', function (Blueprint $table) {
            $table->dropColumn('last_processed_row');
        });
    }
};
