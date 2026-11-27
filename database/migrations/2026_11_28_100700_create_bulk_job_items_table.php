<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Items of a bulk lane job, processed in order of seq, 50 at a time. Each chunk commits on
 * its own, so the first "pending" seq is the checkpoint a restarted worker resumes from.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bulk_job_items')) {
            return;
        }
        Schema::create('bulk_job_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('bulk_job_id');
            $table->unsignedInteger('seq');
            $table->json('payload');
            $table->string('status', 10)->default('pending');   // pending | done | failed | skipped
            $table->json('result')->nullable();
            $table->string('error', 1000)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('updated_at')->nullable();

            $table->unique(['bulk_job_id', 'seq']);
            $table->index(['bulk_job_id', 'status', 'seq']);   // next chunk; counts
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bulk_job_items');
    }
};
