<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp Lite edits: when a message is edited on WhatsApp (by the customer, a group
 * member, or our own number) the stored text is replaced and the first version is kept
 * here, so screens can show "Edited" with the original and webhooks can send both.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['walite_messages', 'walite_group_messages'] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'original_body')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->text('original_body')->nullable()->after('body');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['walite_messages', 'walite_group_messages'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'original_body')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('original_body'));
            }
        }
    }
};
