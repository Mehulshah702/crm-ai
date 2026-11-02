<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stage_change_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->constrained('users')->cascadeOnDelete();
            $table->string('name')->default('Untitled Rule');
            $table->enum('status', ['active', 'draft'])->default('active');

            $table->string('trigger_pipeline_type')->nullable();
            $table->unsignedBigInteger('trigger_pipeline_id')->nullable();
            $table->unsignedBigInteger('trigger_stage_id')->nullable();

            $table->boolean('action_move_lead')->default(false);
            $table->unsignedBigInteger('action_move_pipeline_id')->nullable();
            $table->unsignedBigInteger('action_move_stage_id')->nullable();

            $table->boolean('action_label_change')->default(false);
            $table->foreignId('action_label_id')->nullable()->constrained('tags')->nullOnDelete();

            $table->boolean('action_transfer_user')->default(false);
            $table->foreignId('action_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->boolean('action_reminder')->default(false);

            $table->boolean('action_priority_change')->default(false);
            $table->string('action_priority')->nullable();
            $table->string('action_priority_shift')->nullable();

            $table->boolean('action_send_email')->default(false);
            $table->boolean('action_courier')->default(false);
            $table->boolean('action_whatsapp_followup')->default(false);
            $table->boolean('action_whatsapp_api')->default(false);
            $table->boolean('action_delete_contact')->default(false);

            $table->enum('action_false_type', ['skip', 'move', 'notify'])->default('skip');
            $table->unsignedBigInteger('action_false_pipeline_id')->nullable();
            $table->unsignedBigInteger('action_false_stage_id')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stage_change_rules');
    }
};
