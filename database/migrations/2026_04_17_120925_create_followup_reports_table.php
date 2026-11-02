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
        Schema::create('followup_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('followup_id')->constrained('followups')->cascadeOnDelete();
            $table->text('report_note')->nullable();
            $table->enum('action_type', [
                'note',
                'call',
                'meeting',
                'reschedule',
                'close'
            ])->nullable();
            $table->dateTime('next_followup_date')->nullable();
            $table->enum('status_after', [
                'pending',
                'completed',
                'closed',
                'rescheduled'
            ])->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('followup_reports');
    }
};
