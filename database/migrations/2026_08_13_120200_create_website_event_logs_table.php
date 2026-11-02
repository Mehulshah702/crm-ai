<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every event received, and what the CRM did with it.
     *
     * This is what the admin looks at when the website developer says "I sent
     * it" and no lead moved, so the outcome column is written in plain English
     * for every path, including the ones where nothing happened on purpose.
     */
    public function up(): void
    {
        Schema::create('website_event_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('website_integration_id');
            $table->unsignedBigInteger('admin_id');

            $table->string('event');
            $table->string('event_id')->nullable();     // the website's own id
            $table->string('customer_id')->nullable();
            $table->json('payload')->nullable();

            $table->unsignedBigInteger('contact_id')->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();

            // processed | ignored | failed
            $table->string('status', 20)->default('processed');
            $table->text('outcome')->nullable();

            $table->timestamps();

            $table->foreign('website_integration_id')->references('id')->on('website_integrations')->cascadeOnDelete();

            // Retry protection: a website resending the same event_id is a
            // no-op rather than a second lead movement.
            $table->unique(['website_integration_id', 'event_id']);
            $table->index(['website_integration_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_event_logs');
    }
};
