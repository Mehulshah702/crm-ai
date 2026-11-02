<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A library message can carry one image or PDF alongside its text, exactly
 * like the 24-hour chat composer — the same answer a rule sends can attach a
 * price list PDF or a product photo, not just words.
 *
 * media_url is always a public link Meta fetches itself: either pasted
 * directly or produced by uploading the file to public/whatsapp-media, the
 * same storage the composer and template header uploads already use.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_reply_messages', function (Blueprint $table) {
            $table->string('media_type')->nullable()->after('is_default');
            $table->string('media_url')->nullable()->after('media_type');
            $table->string('media_name')->nullable()->after('media_url');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_reply_messages', function (Blueprint $table) {
            $table->dropColumn(['media_type', 'media_url', 'media_name']);
        });
    }
};
