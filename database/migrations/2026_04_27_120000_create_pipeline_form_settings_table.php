<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pipeline_form_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pipeline_id');
            $table->string('field_key');
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();

            $table->foreign('pipeline_id')->references('id')->on('pipelines')->onDelete('cascade');
            $table->unique(['pipeline_id', 'field_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pipeline_form_settings');
    }
};
