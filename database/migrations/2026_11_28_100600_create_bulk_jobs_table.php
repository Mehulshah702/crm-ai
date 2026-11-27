<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bulk lane jobs (bulk gate, part 5): one row per bulk_submit / routed bulk process. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bulk_jobs')) {
            return;
        }
        Schema::create('bulk_jobs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('company_id');
            $table->string('type', 40);                         // read_leads | create_notes | update_leads | import_contacts | …
            $table->json('params')->nullable();
            $table->string('status', 12)->default('queued');    // queued | running | paused | done | failed | cancelled
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('done_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->unsignedTinyInteger('priority')->default(5);   // higher first within a company
            $table->string('origin', 20)->default('bulk_action');
            $table->string('bulk_batch_id', 36);
            $table->string('source', 20)->default('api');      // mcp | rest | ui | telecaller | …
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('result_file')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('last_served_at', 6)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);                        // a company's open jobs
            $table->index(['status', 'priority', 'last_served_at']);        // worker: next job
            $table->index('bulk_batch_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bulk_jobs');
    }
};
