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
        Schema::create('call_followup_template_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('call_followup_template_id')->constrained('call_followup_templates')->cascadeOnDelete();
            $table->integer('day_offset');
            $table->string('title')->nullable();
            $table->longText('description')->nullable();
            $table->foreignId('call_followup_type_id')->nullable()->constrained('call_followup_types')->cascadeOnDelete();
            $table->enum('priority', ['urgent_high', 'very_high', 'high', 'medium', 'low', 'very_low'])->default('medium');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('call_followup_template_items');
    }
};
