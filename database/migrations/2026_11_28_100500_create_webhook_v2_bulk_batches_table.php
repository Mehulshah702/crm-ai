<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bulk batches seen by webhooks v2 (bulk gate). When a batch has been quiet for a while
 * it is summed up into one bulk.completed event; summarized_through_id lets a batch that
 * gets more events later be summed up again for just the new ones.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('webhook_v2_bulk_batches')) {
            return;
        }
        Schema::create('webhook_v2_bulk_batches', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('bulk_batch_id', 36);
            $table->unsignedBigInteger('company_id');
            $table->string('origin', 20);
            $table->unsignedBigInteger('first_event_id');
            $table->unsignedBigInteger('last_event_id');
            $table->unsignedBigInteger('summarized_through_id')->default(0);
            $table->dateTime('started_at', 3);
            $table->dateTime('last_event_at', 3);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'bulk_batch_id']);
            $table->index(['completed_at', 'last_event_at']);     // batches to close
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_v2_bulk_batches');
    }
};
