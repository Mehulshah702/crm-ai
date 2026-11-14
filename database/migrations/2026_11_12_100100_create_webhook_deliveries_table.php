<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One event sent (or being sent) to one endpoint. It is the outbox and
     * the delivery log at the same time: the row is written first, then a
     * queue job sends it, and retries read their schedule from this row.
     *
     * status: pending -> sending -> success
     *                            -> retrying -> sending -> ... -> failed
     */
    public function up(): void
    {
        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('webhook_endpoint_id')->constrained('webhook_endpoints')->cascadeOnDelete();
            $table->unsignedBigInteger('admin_id');

            $table->string('event', 64);                  // lead.stage_changed
            $table->uuid('event_id');                     // same for every endpoint of one event
            $table->uuid('delivery_id')->unique();        // X-Setu-Delivery header

            // The record the event is about, so a *.created payload can be
            // refreshed on the first attempt (phones/emails saved just after).
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->boolean('refresh_on_send')->default(false);

            $table->json('payload');

            $table->string('status', 16)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('delivered_at')->nullable();

            $table->unsignedSmallInteger('response_status')->nullable();
            $table->text('response_body')->nullable();    // first 2,000 characters
            $table->string('error', 1000)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();

            $table->timestamps();

            $table->index(['status', 'next_attempt_at']);
            $table->index(['webhook_endpoint_id', 'id']);
            $table->index(['admin_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
    }
};
