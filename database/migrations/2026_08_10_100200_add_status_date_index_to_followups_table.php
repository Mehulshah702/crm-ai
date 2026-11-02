<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The nightly follow-up sweep filters on exactly these two columns, in this
 * order, in both of its passes — "in_progress before today" and "pending on
 * today" — and until now the table carried no index on either. The sweep
 * therefore scanned every follow-up row ever written, every night.
 *
 * Status first: it is the more selective of the two once the table has years
 * of terminal (completed / cancelled) rows in it, and it is the column both
 * passes match by equality.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('followups', function (Blueprint $table) {
            $table->index(['status', 'followup_date'], 'followups_status_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('followups', function (Blueprint $table) {
            $table->dropIndex('followups_status_date_index');
        });
    }
};
