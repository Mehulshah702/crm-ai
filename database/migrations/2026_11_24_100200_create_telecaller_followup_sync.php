<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pushing call follow-ups to Telecaller (app/CallFollowups/Telecaller): one row per follow-up that
 * has to reach Telecaller, kept small so the same follow-up changing three times is sent once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telecaller_followup_sync', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->index();
            $table->unsignedBigInteger('followup_id')->unique();
            $table->string('status', 10)->default('dirty');     // dirty | sent | failed | skipped
            $table->string('payload_hash', 40)->nullable();      // of what Telecaller last accepted
            $table->unsignedBigInteger('telecaller_task_id')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'next_attempt_at'], 'tfs_status_due');
        });

        // Per company: send this company's call follow-ups to Telecaller. Off until the owner switches it on.
        if (Schema::hasTable('telecaller_settings') && ! Schema::hasColumn('telecaller_settings', 'push_followups')) {
            Schema::table('telecaller_settings', function (Blueprint $table) {
                $table->boolean('push_followups')->default(false)->after('enabled');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('telecaller_followup_sync');
        if (Schema::hasColumn('telecaller_settings', 'push_followups')) {
            Schema::table('telecaller_settings', function (Blueprint $table) {
                $table->dropColumn('push_followups');
            });
        }
    }
};
