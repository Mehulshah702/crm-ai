<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One outgoing webhook URL of one company (admin account).
     *
     * admin_id is the company: every lead, contact and follow-up already
     * carries it, so an event is only ever sent to that company's own URLs.
     */
    public function up(): void
    {
        Schema::create('webhook_endpoints', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->unsignedBigInteger('created_by')->nullable();

            $table->string('name');                       // "Zapier - new leads"
            $table->string('url', 2000);                  // where events are POSTed
            $table->text('secret');                       // encrypted, signs every request
            $table->json('events');                       // ["lead.created", ...] or ["*"]
            $table->string('description', 500)->nullable();

            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->string('disabled_reason')->nullable();

            $table->timestamp('last_delivery_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_failure_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['admin_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_endpoints');
    }
};
