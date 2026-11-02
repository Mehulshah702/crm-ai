<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Data Source page can import a sheet straight into one of its stages.
     * The batch remembers which stage, so that page can show (and revert) its
     * own last import rather than whatever was last imported on Contacts.
     */
    public function up(): void
    {
        Schema::table('contact_import_batches', function (Blueprint $table) {
            $table->foreignId('datasource_stage_id')->nullable()->after('created_by')
                ->constrained('data_source_stages')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('contact_import_batches', function (Blueprint $table) {
            $table->dropForeign(['datasource_stage_id']);
            $table->dropColumn('datasource_stage_id');
        });
    }
};
