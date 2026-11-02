<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_import_batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('file_name')->nullable();
            $table->unsignedInteger('total_rows')->default(0);      // data rows found in the file
            $table->unsignedInteger('imported_count')->default(0);  // contacts actually created
            $table->unsignedInteger('skipped_count')->default(0);   // rows rejected (blank/invalid/duplicate)
            $table->unsignedInteger('reverted_count')->default(0);  // contacts removed by the revert
            $table->enum('status', ['completed', 'reverted'])->default('completed');
            $table->json('issues')->nullable();                     // per-row reasons, capped for display
            $table->timestamp('reverted_at')->nullable();
            $table->unsignedBigInteger('reverted_by')->nullable();
            $table->timestamps();

            $table->foreign('admin_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index(['admin_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_import_batches');
    }
};
