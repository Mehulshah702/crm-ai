<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Setu-SMS tells SetuCRM when an SMS it was asked to send has failed for good (event "sms.failed"), and the person who wrote it gets a bell.
 * This table remembers each failed SMS once (unique per message: Setu-SMS retries a call it did not hear back from, the second time changes nothing)
 * and who was told.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('setusms_failed_events')) {
            Schema::create('setusms_failed_events', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('admin_id');
                $t->unsignedBigInteger('lead_id')->nullable();
                $t->unsignedBigInteger('sms_message_id');                    // the failed SMS, in Setu-SMS's sms_messages
                $t->unsignedBigInteger('notified_user_id')->nullable();      // the one person the bell was addressed to (null: everyone who may see the lead)
                $t->string('source', 20)->nullable();                        // manual | ai | stage_rule
                $t->timestamps();
                $t->unique(['admin_id', 'sms_message_id'], 'setusms_failed_msg_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('setusms_failed_events');
    }
};
