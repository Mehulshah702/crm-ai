<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One Google Sheet an admin has connected for auto-import. The column
     * mapping is index=>field, the same shape the CSV import mapping step
     * already produces, so ContactImportService::importRows() reads either
     * one identically.
     */
    public function up(): void
    {
        Schema::create('google_sheet_imports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->foreignId('google_drive_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();

            $table->string('spreadsheet_id');
            $table->string('spreadsheet_name');
            $table->string('sheet_tab');
            $table->json('column_mapping');
            $table->string('on_duplicate')->default('skip');
            $table->json('tags')->nullable();

            // Header row counts as row 1; rows after this have been imported.
            $table->unsignedInteger('last_synced_row')->default(1);

            // active | paused | error
            $table->string('status')->default('active');
            $table->timestamp('last_synced_at')->nullable();
            $table->json('last_sync_result')->nullable();

            $table->timestamps();

            $table->foreign('admin_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_sheet_imports');
    }
};
