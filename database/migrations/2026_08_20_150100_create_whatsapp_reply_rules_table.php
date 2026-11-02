<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One branch of a reply automation: "if the customer's reply looks like THIS,
 * answer with THAT". Evaluated in sort_order, first match wins.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_reply_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('whatsapp_reply_automation_id');
            $table->unsignedInteger('sort_order')->default(0);

            // Shown in the builder and in the logs, e.g. "Interested".
            $table->string('label')->nullable();

            // How `keywords` is compared against the reply text. 'any' matches
            // every reply and is the way to write a catch-all branch mid-list.
            $table->enum('match_type', ['contains', 'equals', 'starts_with', 'regex', 'any'])->default('contains');
            $table->json('keywords')->nullable();

            $table->enum('action_type', ['template', 'text'])->default('text');
            $table->unsignedBigInteger('reply_template_id')->nullable();
            $table->json('variable_mappings')->nullable();
            $table->string('header_media_type')->nullable();
            $table->text('header_media_url')->nullable();
            $table->string('header_media_name')->nullable();
            $table->text('reply_text')->nullable();

            // Auto-replies are normally instant; a delay makes the answer feel
            // less robotic, and is capped by the 24h window for free-form text.
            $table->unsignedInteger('delay_value')->nullable();
            $table->enum('delay_unit', ['instant', 'minutes', 'hours', 'days'])->default('instant');

            $table->boolean('is_active')->default(true);
            $table->timestamps();

            // Named explicitly: the generated name for this pair overruns MySQL's
            // 64-character identifier limit.
            $table->index(['whatsapp_reply_automation_id', 'sort_order'], 'wa_reply_rules_automation_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_reply_rules');
    }
};
