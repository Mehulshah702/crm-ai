<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Setu-SMS now has its OWN database, so the numbers of its SMS are only unique inside it. SetuCRM remembers each announced text / failed SMS by that number
 * (setusms_inbound_events, setusms_failed_events). If Setu-SMS's database were ever recreated or restored from an older backup its numbers would start again and
 * collide with these rows: new texts would be dropped as "already seen", silently. Setu-SMS therefore sends the random name of its database (`instance`) with
 * every event, and the key becomes (company, instance, sms message). Rows written before this migration, and events from a Setu-SMS that does not send one, keep
 * instance '' and behave exactly as before.
 */
return new class extends Migration
{
    private const TABLES = ['setusms_inbound_events' => 'setusms_events_msg_unique', 'setusms_failed_events' => 'setusms_failed_msg_unique'];

    public function up(): void
    {
        foreach (self::TABLES as $table => $unique) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, 'instance')) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($unique) {
                $t->string('instance', 32)->default('')->after('admin_id');
                $t->dropUnique($unique);
            });
            Schema::table($table, function (Blueprint $t) use ($unique) {
                $t->unique(['admin_id', 'instance', 'sms_message_id'], $unique);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table => $unique) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'instance')) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($unique) {
                $t->dropUnique($unique);
            });
            Schema::table($table, function (Blueprint $t) use ($unique) {
                $t->dropColumn('instance');
                $t->unique(['admin_id', 'sms_message_id'], $unique);
            });
        }
    }
};
