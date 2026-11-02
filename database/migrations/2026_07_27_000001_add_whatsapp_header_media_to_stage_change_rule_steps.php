<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stage_change_rule_steps', function (Blueprint $table) {
            // Media header (header_1) sent alongside the WhatsApp template for this
            // step. MSG91 fetches the URL itself, so it must be publicly reachable.
            // Guarded so the migration is safe on a DB where the columns already exist.
            if (! Schema::hasColumn('stage_change_rule_steps', 'whatsapp_header_media_type')) {
                $table->string('whatsapp_header_media_type', 20)->nullable()->after('whatsapp_variable_mappings'); // image|video|document
            }
            if (! Schema::hasColumn('stage_change_rule_steps', 'whatsapp_header_media_url')) {
                $table->string('whatsapp_header_media_url', 2048)->nullable()->after('whatsapp_header_media_type');
            }
            if (! Schema::hasColumn('stage_change_rule_steps', 'whatsapp_header_media_name')) {
                $table->string('whatsapp_header_media_name')->nullable()->after('whatsapp_header_media_url');       // original file name (also the document filename)
            }
        });
    }

    public function down(): void
    {
        Schema::table('stage_change_rule_steps', function (Blueprint $table) {
            $table->dropColumn(['whatsapp_header_media_type', 'whatsapp_header_media_url', 'whatsapp_header_media_name']);
        });
    }
};
