<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('setu_saved_searches')) {
            Schema::create('setu_saved_searches', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id')->index();
                $t->unsignedBigInteger('admin_id')->index();
                $t->unsignedBigInteger('pipeline_id')->nullable();
                $t->string('name', 60);
                $t->json('params');
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('setu_card_layouts')) {
            Schema::create('setu_card_layouts', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('pipeline_id')->index();
                $t->unsignedBigInteger('stage_id')->nullable();   // null = pipeline default
                $t->json('fields');
                $t->timestamps();
                $t->unique(['pipeline_id', 'stage_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('setu_card_layouts');
        Schema::dropIfExists('setu_saved_searches');
    }
};
