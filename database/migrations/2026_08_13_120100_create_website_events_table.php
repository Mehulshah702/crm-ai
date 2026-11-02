<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which stage each event points at, for one website.
     *
     * The list of possible events lives in code (WebsiteEventCatalogue), not
     * here — a row is only a mapping. That is why there is no label, no toggle
     * and no rule column: everything an admin decides about an event is the
     * single stage_id, and everything else about it is a property of the
     * event type itself.
     */
    public function up(): void
    {
        Schema::create('website_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('website_integration_id');

            $table->string('event');   // a key from WebsiteEventCatalogue

            // Null means "received and logged, but the lead does not move".
            $table->unsignedBigInteger('stage_id')->nullable();

            // "Never received" is the most common integration bug and is
            // otherwise invisible from the CRM side.
            $table->timestamp('last_received_at')->nullable();
            $table->unsignedBigInteger('received_count')->default(0);

            $table->timestamps();

            $table->foreign('website_integration_id')->references('id')->on('website_integrations')->cascadeOnDelete();
            $table->foreign('stage_id')->references('id')->on('pipleline_stages')->nullOnDelete();
            $table->unique(['website_integration_id', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_events');
    }
};
