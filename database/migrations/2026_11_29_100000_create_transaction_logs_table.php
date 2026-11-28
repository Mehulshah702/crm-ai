<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transaction log: one row per request in, call out, mail sent or failed job. The (large)
 * bodies live in transaction_log_bodies so the list page only reads narrow rows and old
 * bodies can be purged on their own.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('transaction_logs')) {
            return;
        }

        Schema::create('transaction_logs', function (Blueprint $table) {
            $table->id();
            $table->char('trace_id', 26);                       // one transaction = every row with the same trace id
            $table->boolean('is_root')->default(false);         // the entry point of the trace (request, job, command, lone call)
            $table->unsignedBigInteger('company_id')->nullable();   // the company (admin user id) it belongs to
            $table->string('actor_type', 12)->default('system');    // user | external | system
            $table->unsignedBigInteger('actor_id')->nullable();     // users.id when a person did it
            $table->string('actor_label', 160)->nullable();
            $table->string('direction', 8);                     // in | out | internal
            $table->string('kind', 12);                         // ui | api | webhook | mcp | http | mail | job
            $table->string('integration', 40)->nullable();
            $table->string('method', 10)->nullable();
            $table->string('host', 190)->nullable();
            $table->string('path', 500)->nullable();            // secrets in the path are masked
            $table->string('route', 160)->nullable();
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->string('outcome', 14);                      // ok | client_error | server_error | failed
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedInteger('request_bytes')->nullable();
            $table->unsignedInteger('response_bytes')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('origin', 24)->nullable();           // bulk gate origin (import, telecaller_sync ...)
            $table->char('bulk_batch_id', 36)->nullable();
            $table->unsignedSmallInteger('attempt')->nullable();
            $table->boolean('signature_valid')->nullable();     // webhooks: did the signature check pass
            $table->string('summary', 255)->nullable();         // one line a person can read
            $table->string('error', 500)->nullable();
            $table->string('ref_type', 40)->nullable();        // e.g. webhook_deliveries
            $table->unsignedBigInteger('ref_id')->nullable();
            $table->boolean('has_body')->default(false);
            $table->dateTime('started_at', 3);
            $table->timestamp('created_at')->nullable();

            $table->index('started_at');
            $table->index(['company_id', 'started_at']);
            $table->index(['actor_id', 'started_at']);
            $table->index(['integration', 'started_at']);
            $table->index(['outcome', 'started_at']);
            $table->index(['direction', 'started_at']);
            $table->index('trace_id');
            $table->index(['ref_type', 'ref_id']);
            $table->index(['has_body', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_logs');
    }
};
