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
        Schema::create('followups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained('pipleline_stages')->cascadeOnDelete();
            $table->enum('type', ['call', 'whatsapp']);
            $table->dateTime('followup_date');
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('link')->nullable();
            $table->enum('priority', ['urgent_high', 'very_high', 'high', 'medium', 'low', 'very_low'])
                ->default('medium');
            $table->enum('status', [
                'pending',
                'in_progress',
                'completed',
                'missed',
                'rescheduled',
                'cancelled'
            ])->default('pending');
            $table->foreignId('parent_followup_id')->nullable()->constrained('followups')->nullOnDelete()->comment("Add the follow up id, only when the followup is reschedule,because it get create from a followup that is already in the table");
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('followups');
    }
};
