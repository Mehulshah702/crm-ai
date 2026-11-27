<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The bulk batch an import ran as (bulk gate): links the import to its change events. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('contact_import_batches', 'bulk_batch_id')) {
            Schema::table('contact_import_batches', function (Blueprint $table) {
                $table->string('bulk_batch_id', 36)->nullable();
                $table->index('bulk_batch_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('contact_import_batches', 'bulk_batch_id')) {
            Schema::table('contact_import_batches', function (Blueprint $table) {
                $table->dropIndex(['bulk_batch_id']);
                $table->dropColumn('bulk_batch_id');
            });
        }
    }
};
