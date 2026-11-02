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
            $table->string('connection_type')->nullable(); // 'google_sheet', 'webhook', 'api'
            $table->string('google_spreadsheet_id')->nullable();
            $table->string('google_sheet_name')->nullable();
            $table->text('google_service_account_json')->nullable();
            $table->string('webhook_url')->nullable();
            $table->string('webhook_secret')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('data_source_stages', function (Blueprint $table) {
            $table->dropColumn([
                'connection_type',
                'google_spreadsheet_id',
                'google_sheet_name',
                'google_service_account_json',
                'webhook_url',
                'webhook_secret'
            ]);
        });
    }
};
