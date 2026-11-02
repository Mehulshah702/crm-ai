<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bulk_sms_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bulk_sms_batch_id')->constrained('bulk_sms_batches')->cascadeOnDelete();
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->string('name')->nullable();
            $table->string('phone');
            $table->unsignedBigInteger('stage_id')->nullable();
            $table->string('stage_name')->nullable();
            $table->unsignedBigInteger('pipeline_id')->nullable();
            $table->string('pipeline_name')->nullable();
            $table->enum('status', ['pending', 'sending', 'sent', 'failed'])->default('pending');
            $table->text('error')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['bulk_sms_batch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bulk_sms_recipients');
    }
};
