<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp Lite reconnect catch-up goes through the bulk lane (docs/PLAN-bulk-gate.md):
 *  - walite_accounts.last_disconnected_at: when the number's connection last dropped (from the gateway);
 *  - walite_messages.catchup: delivered as catch-up after a reconnect and handled as bulk (not live);
 *  - change_events.origin: new value walite_sync. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('walite_accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('walite_accounts', 'last_disconnected_at')) {
                $table->timestamp('last_disconnected_at')->nullable()->after('connected_at');
            }
        });
        Schema::table('walite_messages', function (Blueprint $table) {
            if (! Schema::hasColumn('walite_messages', 'catchup')) {
                $table->boolean('catchup')->default(false)->after('is_history');
            }
        });
        if (Schema::hasTable('change_events') && DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE change_events MODIFY origin ENUM('user','api','mcp','import','telecaller_sync','sheet_sync','bulk_action','system','walite_sync') NOT NULL");
        }
    }

    public function down(): void
    {
        // The enum value stays (rows may use it); the two columns can go.
        Schema::table('walite_messages', function (Blueprint $table) {
            $table->dropColumn('catchup');
        });
        Schema::table('walite_accounts', function (Blueprint $table) {
            $table->dropColumn('last_disconnected_at');
        });
    }
};
