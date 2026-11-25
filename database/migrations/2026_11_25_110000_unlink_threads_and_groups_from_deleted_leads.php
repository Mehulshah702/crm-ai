<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Same clean-up as 2026_11_25_100000 (WhatsApp chats), for the other places that remember "this
 * conversation has a lead": Messenger / Instagram threads, WhatsApp groups and group members.
 * Deleting a lead never cleared them, so a person or group could not get a lead again, and lists
 * showed a deleted lead. The code now drops such a link itself when the next message arrives;
 * this clears the ones already stranded. No lead is created here. Safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('leads')) {
            return;
        }

        foreach ([
            'social_threads' => ['lead_id' => null, 'contact_id' => null],
            'walite_groups' => ['lead_id' => null],
            'walite_group_members' => ['lead_id' => null],
        ] as $table => $clear) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'lead_id')) {
                continue;
            }
            $clear = array_filter($clear, fn ($v, $column) => Schema::hasColumn($table, $column), ARRAY_FILTER_USE_BOTH);

            DB::table($table)
                ->whereNotNull('lead_id')
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('leads')
                    ->whereColumn('leads.id', $table.'.lead_id')->whereNull('leads.deleted_at'))
                ->update($clear);
        }
    }

    public function down(): void
    {
        // The deleted links cannot be restored, and should not be.
    }
};
