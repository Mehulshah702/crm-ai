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
            $table->json('google_column_mapping')->nullable()->after('google_service_account_json');
        });
    }

    public function down(): void
    {
        Schema::table('data_source_stages', function (Blueprint $table) {
            $table->dropColumn('google_column_mapping');
        });
    }
};
