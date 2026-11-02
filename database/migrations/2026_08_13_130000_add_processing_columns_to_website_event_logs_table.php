<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Turns the log table into its own durable work queue.
     *
     * The row is written the moment the website calls, before anything can go
     * wrong, and is only marked done once the lead has actually moved. That
     * makes the log the single source of truth for "what still needs doing",
     * so an event cannot be lost to a crashed process, a restarted server, or
     * a queue worker nobody remembered to start.
     */
    public function up(): void
    {
        Schema::table('website_event_logs', function (Blueprint $table) {
            // How many times processing has been attempted. Guards against an
            // event that fails forever being retried forever.
            $table->unsignedTinyInteger('attempts')->default(0)->after('status');

            // When a process took ownership of this row. A claim older than a
            // few minutes means that process died, and the row is fair game
            // again — this is what makes recovery automatic.
            $table->timestamp('claimed_at')->nullable()->after('attempts');

            // The lookup the pump does constantly: oldest unfinished work first.
            $table->index(['status', 'id'], 'website_event_logs_status_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('website_event_logs', function (Blueprint $table) {
            $table->dropIndex('website_event_logs_status_id_index');
            $table->dropColumn(['attempts', 'claimed_at']);
        });
    }
};
