<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A remote catalogue an admin pulls products from.
 *
 * The URL is stored whole, key and all, because that is how these endpoints are
 * handed out (…/api/v1/products?key=xxx). One admin may connect several.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_api_sources', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('url', 1000);
            $table->unsignedBigInteger('admin_id');
            $table->unsignedBigInteger('created_by');
            // Outcome of the last run, shown next to the source in the UI.
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_sync_result', 500)->nullable();
            $table->timestamps();

            $table->foreign('admin_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('cascade');
            $table->index('admin_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_api_sources');
    }
};
