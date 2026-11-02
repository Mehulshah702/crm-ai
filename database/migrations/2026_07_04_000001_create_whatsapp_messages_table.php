<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->string('phone');
            // 'outbound' for messages we send; 'inbound' reserved for the MSG91
            // reply webhook so customer replies can be threaded here later.
            $table->enum('direction', ['outbound', 'inbound'])->default('outbound');
            // Origin of the send: bulk, automation, datasource_automation, manual.
            $table->string('source')->nullable();
            $table->unsignedBigInteger('whatsapp_api_template_id')->nullable();
            $table->string('template_name')->nullable();
            // The rendered message text (placeholders already substituted).
            $table->text('body')->nullable();
            $table->enum('status', ['queued', 'sent', 'failed', 'delivered', 'read', 'received'])->default('sent');
            $table->text('error')->nullable();
            // MSG91 message id, when available, for correlating status callbacks.
            $table->string('provider_message_id')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['lead_id', 'created_at']);
            $table->index(['contact_id', 'created_at']);
            $table->index('provider_message_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
    }
};
