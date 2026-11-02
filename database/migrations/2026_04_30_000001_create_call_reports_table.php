<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_history_id');
            $table->unsignedBigInteger('lead_id');
            $table->string('outcome_type');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign('lead_history_id')->references('id')->on('lead_histories')->onDelete('cascade');
            $table->foreign('lead_id')->references('id')->on('leads')->onDelete('cascade');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('cascade');

            $table->index('lead_id');
            $table->index('outcome_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_reports');
    }
};
