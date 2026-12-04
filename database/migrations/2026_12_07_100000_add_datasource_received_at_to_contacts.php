<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When a Data Source contact last arrived (webhook / Google Sheet). A repeat
 * submission for a contact still waiting in the same stage bumps this instead
 * of creating a "duplicate" contact, and the board orders by it so that card
 * comes back to the top.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('contacts', 'datasource_received_at')) {
            Schema::table('contacts', function (Blueprint $table) {
                $table->timestamp('datasource_received_at')->nullable()->after('datasource_stage_id');
                $table->index(['datasource_stage_id', 'datasource_received_at'], 'contacts_ds_stage_received_idx');
            });
        }

        DB::table('contacts')->whereNull('datasource_received_at')->update(['datasource_received_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('contacts', 'datasource_received_at')) {
            Schema::table('contacts', function (Blueprint $table) {
                $table->dropIndex('contacts_ds_stage_received_idx');
                $table->dropColumn('datasource_received_at');
            });
        }
    }
};
