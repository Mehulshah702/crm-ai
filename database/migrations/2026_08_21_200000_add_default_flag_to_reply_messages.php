<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tenant's default reply — the one to fall back on.
 *
 * Used as the last resort when nothing else produced an answer: in AI mode when
 * the model cannot decide (or is rate-limited, or offline) and the rule has no
 * fallback of its own. Without it those replies go unanswered, which is the
 * worst outcome for the customer.
 *
 * At most one per tenant; the model enforces that on save.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_reply_messages', function (Blueprint $table) {
            $table->boolean('is_default')->default(false)->after('ai_hint');
            $table->index(['admin_id', 'is_default']);
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_reply_messages', function (Blueprint $table) {
            $table->dropIndex(['admin_id', 'is_default']);
            $table->dropColumn('is_default');
        });
    }
};
