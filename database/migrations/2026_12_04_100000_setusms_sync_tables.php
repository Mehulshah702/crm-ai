<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Setu-SMS has its own database and keeps a copy of what it needs from here (docs/setu-sms-sync.md).
 *  - setusms_changes: the change log of the four big tables (leads, contacts, their phones and emails): which row of which table changed, and how
 *    (upsert | delete). Setu-SMS reads it with a cursor (the id). Only written while the link is on; pruned after 7 days (setusms:prune).
 *  - setusms_timeline_keys: the keys of timeline rows Setu-SMS already asked us to write, so a retried call writes nothing twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('setusms_changes')) {
            Schema::create('setusms_changes', function (Blueprint $t) {
                $t->id();                                          // the sequence: Setu-SMS's cursor
                $t->unsignedBigInteger('admin_id');                // the company
                $t->string('tbl', 40);                             // leads | contacts | contact_company_phones | contact_company_emails
                $t->unsignedBigInteger('row_id');
                $t->string('op', 8);                               // upsert | delete
                $t->timestamp('created_at')->nullable();
                $t->index(['admin_id', 'id'], 'setusms_changes_company_idx');
                $t->index('created_at', 'setusms_changes_created_idx');
            });
        }

        if (! Schema::hasTable('setusms_timeline_keys')) {
            Schema::create('setusms_timeline_keys', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('admin_id');
                $t->string('key', 120);
                $t->timestamp('created_at')->nullable();
                $t->unique(['admin_id', 'key'], 'setusms_timeline_key_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('setusms_timeline_keys');
        Schema::dropIfExists('setusms_changes');
    }
};
