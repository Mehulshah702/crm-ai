<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stage_change_rule_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stage_change_rule_id')->constrained('stage_change_rules')->cascadeOnDelete();
            $table->string('action_type')->default('email');
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedInteger('delay_value')->nullable();
            $table->enum('delay_unit', ['minutes', 'hours', 'days', 'instant'])->default('hours');
            $table->foreignId('email_template_id')->nullable()->constrained('email_marketing_templates')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stage_change_rule_steps');
    }
};
