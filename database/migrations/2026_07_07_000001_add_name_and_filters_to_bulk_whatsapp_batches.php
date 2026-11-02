<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bulk_whatsapp_batches', function (Blueprint $table) {
            // User-chosen label for the queue (shown in the batch selector).
            $table->string('name')->nullable()->after('created_by');
            // Snapshot of the contact-attribute filters used to build the audience
            // (source, contact type, location, transport, branding, …).
            $table->json('filters')->nullable()->after('stages');
        });
    }

    public function down(): void
    {
        Schema::table('bulk_whatsapp_batches', function (Blueprint $table) {
            $table->dropColumn(['name', 'filters']);
        });
    }
};
