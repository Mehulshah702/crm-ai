<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An import can now fill in contacts that already existed instead of
     * skipping their row, so the batch record has to say how many it touched —
     * those are the ones a revert cannot undo.
     */
    public function up(): void
    {
        Schema::table('contact_import_batches', function (Blueprint $table) {
            $table->unsignedInteger('updated_count')->default(0)->after('imported_count');
        });
    }

    public function down(): void
    {
        Schema::table('contact_import_batches', function (Blueprint $table) {
            $table->dropColumn('updated_count');
        });
    }
};
