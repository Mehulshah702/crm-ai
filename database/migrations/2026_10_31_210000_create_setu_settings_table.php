<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Company settings saved from the screens (AI connector…). Secrets are stored encrypted. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('setu_settings')) {
            return;
        }
        Schema::create('setu_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('admin_id');
            $t->string('key', 80);
            $t->text('value')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['admin_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('setu_settings');
    }
};
