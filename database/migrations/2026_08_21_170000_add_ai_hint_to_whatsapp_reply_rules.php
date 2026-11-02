<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plain-language description of when an answer applies, for AI mode.
 *
 * In keyword mode a branch explains itself: the keywords ARE the condition. In
 * AI mode there are no keywords — the branches are just a pool of candidate
 * answers — so the model needs to be told what each one is for. "Customer is
 * asking about price" is the sort of thing that goes here.
 *
 * Nullable because keyword-mode branches never need one, and an AI-mode branch
 * can still fall back on its label.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_reply_rules', function (Blueprint $table) {
            $table->text('ai_hint')->nullable()->after('label');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_reply_rules', function (Blueprint $table) {
            $table->dropColumn('ai_hint');
        });
    }
};
