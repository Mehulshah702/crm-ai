<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('formula_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('admin_id')->constrained('users')->cascadeOnDelete();
            $table->enum('status', ['active', 'draft'])->default('active');

            $table->foreignId('trigger_pipeline_id')->nullable()->constrained('pipelines')->nullOnDelete();
            $table->foreignId('trigger_stage_id')->nullable()->constrained('pipleline_stages')->nullOnDelete();

            $table->string('condition_followup_type')->nullable();
            $table->unsignedInteger('condition_count')->default(5);

            $table->foreignId('action_true_pipeline_id')->nullable()->constrained('pipelines')->nullOnDelete();
            $table->foreignId('action_true_stage_id')->nullable()->constrained('pipleline_stages')->nullOnDelete();
            $table->foreignId('action_true_label_id')->nullable()->constrained('tags')->nullOnDelete();
            $table->foreignId('action_true_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action_true_priority')->nullable();
            $table->string('action_true_priority_shift')->nullable(); // 'up' or 'down'

            $table->enum('action_false_type', ['skip', 'move', 'notify'])->default('skip');
            $table->foreignId('action_false_pipeline_id')->nullable()->constrained('pipelines')->nullOnDelete();
            $table->foreignId('action_false_stage_id')->nullable()->constrained('pipleline_stages')->nullOnDelete();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('formula_rules');
    }
};
