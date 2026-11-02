<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per notifiable event. Channel-agnostic on purpose so WhatsApp
        // replies, SMS replies, email replies, etc. all share the same table and
        // navbar bell — new channels only add a `channel`/`type` value.
        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->nullable();      // tenant owner
            $table->string('channel')->default('whatsapp');          // whatsapp|sms|email|...
            $table->string('type')->nullable();                      // e.g. whatsapp_reply
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->string('title');
            $table->text('body')->nullable();                        // preview text
            $table->json('meta')->nullable();                        // {customer_name, phone, ...}
            $table->timestamps();

            $table->index(['admin_id', 'created_at']);
            $table->index('lead_id');
            $table->index('channel');
        });

        // Sparse, per-user read state. Absence of a row = unread for that user,
        // so one user reading a notification never clears it for another (the
        // admin sees a superset of what employees see).
        Schema::create('notification_reads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('notification_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->unique(['notification_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_reads');
        Schema::dropIfExists('app_notifications');
    }
};
