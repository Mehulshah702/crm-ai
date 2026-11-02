<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "When should this be used?", stored on the library entry itself.
 *
 * The AI chooses from the whole library rather than from a per-rule shortlist,
 * so the description of when an answer applies belongs to the answer — written
 * once where it is created, not repeated in every rule that might send it.
 *
 * Optional throughout: a message's own wording is usually description enough,
 * and a hint is there for the cases where it is not.
 *
 * On templates this is a local column MSG91 knows nothing about. The sync uses
 * updateOrCreate and only writes the columns it fetches, so a hint written here
 * survives every resync.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_reply_messages', function (Blueprint $table) {
            $table->text('ai_hint')->nullable()->after('body');
        });

        Schema::table('whatsapp_api_templates', function (Blueprint $table) {
            $table->text('ai_hint')->nullable()->after('template_components');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_reply_messages', fn (Blueprint $t) => $t->dropColumn('ai_hint'));
        Schema::table('whatsapp_api_templates', fn (Blueprint $t) => $t->dropColumn('ai_hint'));
    }
};
