<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Make "duplicate" mean "the same event for the same person", not merely
     * "an id I have seen before".
     *
     * A website is entitled to reuse an id — sequential customer ids get
     * recycled when a test store is reseeded, and a shop that numbers events
     * per customer will collide the day it renumbers. Under the old key that
     * silently swallowed a real shopper: the CRM answered "already handled"
     * and no lead was ever created. Losing a lead is far worse than
     * processing one event twice, and the forward-only rule already makes the
     * second pass harmless.
     *
     * Adding the fingerprint to the unique key keeps genuine retries
     * deduplicated — identical body, identical hash, same collision as before
     * — while letting a reused id through when it plainly describes somebody
     * else.
     */
    public function up(): void
    {
        Schema::table('website_event_logs', function (Blueprint $table) {
            $table->char('payload_hash', 40)->nullable()->after('payload');
        });

        // Existing rows predate the column. Give each one a value derived the
        // same way the application does, so an old event retried tomorrow is
        // still recognised as a retry rather than reprocessed.
        foreach (DB::table('website_event_logs')->select('id', 'event', 'customer_id', 'payload')->cursor() as $row) {
            $payload = json_decode($row->payload ?? '[]', true) ?: [];
            $data    = is_array($payload['data'] ?? null) ? $payload['data'] : [];

            DB::table('website_event_logs')->where('id', $row->id)->update([
                'payload_hash' => \App\Models\WebsiteEventLog::fingerprint($row->event, $row->customer_id, $data),
            ]);
        }

        Schema::table('website_event_logs', function (Blueprint $table) {
            $table->dropUnique('website_event_logs_website_integration_id_event_id_unique');
            $table->unique(['website_integration_id', 'event_id', 'payload_hash'], 'website_event_logs_dedupe_unique');
        });
    }

    public function down(): void
    {
        Schema::table('website_event_logs', function (Blueprint $table) {
            $table->dropUnique('website_event_logs_dedupe_unique');
            $table->unique(['website_integration_id', 'event_id']);
            $table->dropColumn('payload_hash');
        });
    }
};
