<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('whatsapp_followup_template_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('whatsapp_followup_template_id');
            $table->foreign('whatsapp_followup_template_id', 'wfti_template_fk')
                ->references('id')
                ->on('whatsapp_followup_templates')
                ->cascadeOnDelete();
            $table->integer('day_offset');
            $table->string('title')->nullable();
            $table->string('link')->nullable();
            $table->longText('description')->nullable();
            $table->enum('priority', ['urgent_high', 'very_high', 'high', 'medium', 'low', 'very_low'])
                ->default('medium');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whatsapp_followup_template_items');
    }
};
