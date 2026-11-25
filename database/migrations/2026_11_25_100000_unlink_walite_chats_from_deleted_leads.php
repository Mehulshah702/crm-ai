<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp Lite: deleting a lead never cleared walite_chats.lead_id, so the chat kept pointing at the
 * deleted lead and the number could not become a lead again when it wrote next. MessageIngestor now
 * drops such a link itself when the number messages. This clears the ones already stranded, so the
 * "unlinked" filter, salesbots and webhooks stop using a dead lead. No lead is created here: a number
 * gets its new lead when it next writes. Safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('walite_chats') || ! Schema::hasTable('leads')) {
            return;
        }

        DB::table('walite_chats')
            ->whereNotNull('lead_id')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('leads')
                ->whereColumn('leads.id', 'walite_chats.lead_id')->whereNull('leads.deleted_at'))
            ->update(['lead_id' => null, 'contact_id' => null]);
    }

    public function down(): void
    {
        // The deleted links cannot be restored, and should not be.
    }
};
