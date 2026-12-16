<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Night AI (a Telecaller phone answers a night call itself), SetuCRM side:
 *  - telecaller_settings: the switch, the settings pushed to Telecaller, and whether the last push worked;
 *  - telecaller_calls.answered_by: 'ai' marks the calls the Night calls page lists (never any older row);
 *  - telecaller_night_alerts: one row per bell alert already raised, so a command that runs every few minutes never alerts twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telecaller_settings', function (Blueprint $t) {
            $t->boolean('night_ai')->default(false);
            $t->json('night_settings')->nullable();               // window, ring/listen/hard stop, greetings, text-to-caller switch and wording
            $t->timestamp('night_pushed_at')->nullable();         // when Telecaller last accepted the settings
            $t->string('night_push_error', 300)->nullable();      // why the last push failed (null = it worked or none was tried)
        });

        Schema::table('telecaller_calls', function (Blueprint $t) {
            $t->string('answered_by', 10)->nullable()->index();
        });

        Schema::create('telecaller_night_alerts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('admin_id');
            $t->string('kind', 20);                                // morning | not_ready
            $t->string('alert_key', 120);                          // the day (+ who / which phones) the alert was about
            $t->timestamps();
            $t->unique(['admin_id', 'kind', 'alert_key'], 'telecaller_night_alerts_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telecaller_night_alerts');
        Schema::table('telecaller_calls', function (Blueprint $t) {
            $t->dropIndex(['answered_by']);
            $t->dropColumn('answered_by');
        });
        Schema::table('telecaller_settings', function (Blueprint $t) {
            $t->dropColumn(['night_ai', 'night_settings', 'night_pushed_at', 'night_push_error']);
        });
    }
};
