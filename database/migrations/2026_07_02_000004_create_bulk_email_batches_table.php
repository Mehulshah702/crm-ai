<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bulk_email_batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->enum('source_type', ['sales', 'datasource'])->default('sales');
            $table->unsignedBigInteger('email_marketing_template_id')->nullable();
            $table->enum('status', ['draft', 'queued', 'processing', 'completed', 'failed'])->default('draft');
            $table->unsignedInteger('total_count')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->json('stages')->nullable(); // snapshot of selected stages for display/history
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->foreign('admin_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('email_marketing_template_id')->references('id')->on('email_marketing_templates')->nullOnDelete();
            $table->index(['admin_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bulk_email_batches');
    }
};
