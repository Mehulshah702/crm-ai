<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Removing a WhatsApp Lite number archives it instead of deleting it, so its
 * chats stay on every lead's timeline (Kommo keeps the conversation on the lead).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('walite_accounts', 'deleted_at')) {
            Schema::table('walite_accounts', fn (Blueprint $t) => $t->softDeletes());
        }
    }

    public function down(): void
    {
        Schema::table('walite_accounts', fn (Blueprint $t) => $t->dropSoftDeletes());
    }
};
