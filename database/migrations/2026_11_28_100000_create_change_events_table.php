<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The durable change log (bulk gate, part 1). One row per change to a lead, contact,
 * note, follow-up, call or message, written in the same transaction as the change.
 * The auto-increment id is the global cursor for sync_changes and webhooks v2.
 * Rows are only written for companies that have the change log switched on.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('change_events')) {
            return;
        }

        Schema::create('change_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('event_uuid')->unique();
            $table->unsignedBigInteger('company_id');          // the admin user (admin_id elsewhere)
            $table->string('event_type', 64);
            $table->string('subject_type', 32);
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->dateTime('occurred_at', 3);
            $table->enum('origin', ['user', 'api', 'mcp', 'import', 'telecaller_sync', 'sheet_sync', 'bulk_action', 'system']);
            $table->string('bulk_batch_id', 36)->nullable();
            $table->json('payload');                            // the "data" part, frozen at write time
            $table->timestamp('created_at')->nullable();

            $table->index(['company_id', 'id']);                // sync_changes, fan-out
            $table->index(['company_id', 'event_type', 'id']);  // sync_changes with a types filter
            $table->index(['lead_id', 'id']);                   // per-lead order and history
            $table->index(['bulk_batch_id', 'event_type']);     // bulk summaries and result files
            $table->index('occurred_at');                       // retention purge
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('change_events');
    }
};
