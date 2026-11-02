<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per vacation period taken by a pipeline.
 *
 * The row with a null `resumed_at` is the pipeline's current vacation; there
 * can only ever be one, which the service enforces. Two jobs are done here
 * that `pipelines.is_paused` alone cannot do:
 *
 *   - `paused_at` is what the resume shift measures against. Without it we
 *     could not know how far to push follow-up dates forward.
 *   - `shifted_days`, stamped in the same transaction that closes the row,
 *     makes resuming idempotent. A double-submitted resume finds the row
 *     already closed and shifts nothing, instead of moving every follow-up
 *     forward a second time.
 *
 * Closed rows are kept as the audit trail of who paused what, when, and how
 * much work moved as a result.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pipeline_vacations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pipeline_id')->constrained('pipelines')->cascadeOnDelete();
            $table->dateTime('paused_at');
            $table->dateTime('resumed_at')->nullable();
            $table->foreignId('paused_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('resumed_by')->nullable()->constrained('users')->nullOnDelete();
            // Whole days the follow-ups of this pipeline were moved forward on
            // resume. Null while the vacation is still open, 0 for a vacation
            // that started and ended on the same day.
            $table->unsignedInteger('shifted_days')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            // "The open vacation for this pipeline" is the only lookup that
            // happens outside an explicit id fetch.
            $table->index(['pipeline_id', 'resumed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pipeline_vacations');
    }
};
