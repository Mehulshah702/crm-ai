<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Webhooks v2 outbox: one row per (v2 endpoint × change event) that passed the endpoint's
 * filter. "skipped" = a bulk event an endpoint in summary mode does not get one by one.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('webhook_v2_items')) {
            return;
        }
        Schema::create('webhook_v2_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('endpoint_id');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('change_event_id');
            $table->string('lead_key', 48);                       // "lead:12" or "<subject>:<id>": per-lead order
            $table->string('status', 12)->default('pending');     // pending | in_flight | done | failed | skipped
            $table->unsignedBigInteger('send_id')->nullable();
            $table->timestamps();

            $table->unique(['endpoint_id', 'change_event_id']);
            $table->index(['endpoint_id', 'status', 'id']);          // next items of an endpoint
            $table->index(['company_id', 'status', 'id']);           // companies with work; health screen
            $table->index(['endpoint_id', 'lead_key', 'status']);    // per-lead order
            $table->index('send_id');
            $table->index('created_at');                             // prune
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_v2_items');
    }
};
