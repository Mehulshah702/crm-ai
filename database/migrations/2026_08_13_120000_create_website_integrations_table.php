<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One connected website. The token sits in the webhook URL and says which
     * website is speaking; the secret is sent as a header and proves it.
     */
    public function up(): void
    {
        Schema::create('website_integrations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->unsignedBigInteger('created_by')->nullable();

            $table->string('name');                          // "Urjiva"
            $table->string('webhook_token', 64)->unique();   // in the URL
            $table->string('webhook_secret', 64);            // X-Webhook-Secret

            // Where a new shopper's lead is created, and who it belongs to.
            $table->unsignedBigInteger('pipeline_id')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedBigInteger('default_assignee_id')->nullable();

            $table->boolean('is_active')->default(true);
            $table->timestamp('last_event_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->foreign('pipeline_id')->references('id')->on('pipelines')->nullOnDelete();
            $table->foreign('source_id')->references('id')->on('sources')->nullOnDelete();
            $table->foreign('default_assignee_id')->references('id')->on('users')->nullOnDelete();

            $table->index('admin_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_integrations');
    }
};
