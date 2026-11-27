<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Webhooks v2: one row per HTTP POST (one event, or a batch of up to 50). The body is
 * stored on the first attempt, so a retry sends exactly the same bytes and the same
 * X-Setu-Event-Id / X-Setu-Batch-Id.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('webhook_v2_sends')) {
            return;
        }
        Schema::create('webhook_v2_sends', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('uuid')->unique();                        // X-Setu-Event-Id (single) / X-Setu-Batch-Id (batch)
            $table->unsignedBigInteger('endpoint_id');
            $table->unsignedBigInteger('company_id');
            $table->string('kind', 8);                             // single | batch
            $table->string('event', 64)->nullable();               // single: the event type
            $table->unsignedSmallInteger('item_count')->default(1);
            $table->string('status', 10)->default('pending');      // pending | sending | success | retrying | failed
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->longText('body')->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->text('response_body')->nullable();
            $table->string('error', 1000)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamps();

            $table->index(['status', 'next_attempt_at']);          // retries due
            $table->index(['company_id', 'status']);               // in-flight cap, health screen
            $table->index(['endpoint_id', 'id']);                  // deliveries page
            $table->index('created_at');                           // prune
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_v2_sends');
    }
};
