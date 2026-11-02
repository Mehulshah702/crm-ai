<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Colour code per pipeline stage (board column line, lead header, list badges). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('setu_stage_colors')) {
            return;
        }
        Schema::create('setu_stage_colors', function (Blueprint $t) {
            $t->unsignedBigInteger('stage_id')->primary();
            $t->unsignedBigInteger('pipeline_id')->index();
            $t->string('color', 9);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('setu_stage_colors');
    }
};
