<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** WhatsApp Lite messages (chats and groups) can be edited or deleted for everyone; remember when. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['walite_messages', 'walite_group_messages'] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'edited_at')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->timestamp('edited_at')->nullable();
                    $t->timestamp('revoked_at')->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['walite_messages', 'walite_group_messages'] as $table) {
            if (Schema::hasColumn($table, 'edited_at')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['edited_at', 'revoked_at']));
            }
        }
    }
};
