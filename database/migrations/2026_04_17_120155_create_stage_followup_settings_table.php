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
        Schema::create('stage_followup_settings', function (Blueprint $table) {
            $table->id();

            $table->integer('lead_limit')->default(50);

            $table->foreignId('stage_id')->constrained('pipleline_stages')->cascadeOnDelete();

            $table->unsignedBigInteger('call_followup_template_id')->nullable();
            $table->foreign('call_followup_template_id', 'sfs_call_tpl_fk')->references('id')->on('call_followup_templates')->nullOnDelete();

            $table->unsignedBigInteger('whatsapp_followup_template_id')->nullable();
            $table->foreign('whatsapp_followup_template_id', 'sfs_wa_tpl_fk')->references('id')->on('whatsapp_followup_templates')->nullOnDelete();

            $table->unsignedBigInteger('created_by')->nullable();
            $table->foreign('created_by', 'sfs_created_fk')->references('id')->on('users')->nullOnDelete();

            $table->unsignedBigInteger('admin_id')->nullable();
            $table->foreign('admin_id', 'sfs_admin_fk')->references('id')->on('users')->cascadeOnDelete();

            $table->unique('stage_id');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stage_followup_settings');
    }
};
