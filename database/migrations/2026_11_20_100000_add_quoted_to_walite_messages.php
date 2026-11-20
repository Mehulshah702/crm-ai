<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Swipe-replies: which earlier message (text, photo or file) a WhatsApp Lite message answers. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['walite_messages', 'walite_group_messages'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                if (! Schema::hasColumn($table, 'quoted_wa_id')) {
                    $t->string('quoted_wa_id', 100)->nullable()->index();
                    $t->string('quoted_type', 20)->nullable();
                    $t->text('quoted_text')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['walite_messages', 'walite_group_messages'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                if (Schema::hasColumn($table, 'quoted_wa_id')) {
                    $t->dropIndex([ 'quoted_wa_id' ]);
                    $t->dropColumn(['quoted_wa_id', 'quoted_type', 'quoted_text']);
                }
            });
        }
    }
};
