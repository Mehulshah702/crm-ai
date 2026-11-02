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
        Schema::create('email_marketing_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('connect_website_id');
            $table->unsignedBigInteger('admin_id');
            $table->unsignedBigInteger('external_id')->nullable();
            $table->string('name');
            $table->timestamps();

            $table->foreign('connect_website_id')
                ->references('id')->on('connect_websites')
                ->onDelete('cascade');
            $table->foreign('admin_id')
                ->references('id')->on('users')
                ->onDelete('cascade');

            $table->index(['connect_website_id', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('email_marketing_templates');
    }
};
