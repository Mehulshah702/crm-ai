<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a {{product_*}} tag falls back to when its product is gone.
 *
 * Templates outlive products — an API sync deletes anything the remote
 * catalogue drops — so a follow-up written months ago must still read as a
 * sentence rather than leaking a raw tag at a customer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_variable_defaults', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->unique();
            $table->string('default_name', 255)->nullable();
            $table->string('default_price', 50)->nullable();
            $table->string('default_sku', 100)->nullable();
            $table->timestamps();

            $table->foreign('admin_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variable_defaults');
    }
};
