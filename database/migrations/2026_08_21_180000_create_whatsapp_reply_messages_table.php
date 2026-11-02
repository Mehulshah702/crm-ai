<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The shared library of custom reply messages.
 *
 * Written once here, reused by any number of reply rules. Editing a message
 * changes it everywhere it is used — that is the point: the same "here is our
 * price list" answer should not be re-typed into six rules and then drift.
 *
 * Approved WhatsApp templates are the other half of the answer library, but
 * they already live in whatsapp_api_templates and are owned by MSG91, so they
 * are read-only and stay where they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_reply_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id');

            // Short label — this is what a rule's answer dropdown shows.
            $table->string('name');

            // The message itself. May carry {{contact.name}}-style placeholders,
            // resolved per recipient at send time.
            $table->text('body');

            $table->timestamps();

            $table->index(['admin_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_reply_messages');
    }
};
