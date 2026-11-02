<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bulk_whatsapp_batches', function (Blueprint $table) {
            // Media header (header_1) sent alongside the template. MSG91 fetches
            // the URL itself, so it must be publicly reachable.
            $table->string('header_media_type', 20)->nullable()->after('variable_mappings'); // image|video|document
            $table->string('header_media_url', 2048)->nullable()->after('header_media_type');
            $table->string('header_media_name')->nullable()->after('header_media_url');      // original file name (also the document filename)
        });
    }

    public function down(): void
    {
        Schema::table('bulk_whatsapp_batches', function (Blueprint $table) {
            $table->dropColumn(['header_media_type', 'header_media_url', 'header_media_name']);
        });
    }
};
