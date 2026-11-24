<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting a company is a four-step process (Super Admin → Companies):
 *   1. "Delete" + type DELETE  → a request is made and the company's whole data is backed up;
 *   2. a warning email with a review link goes to the SetuCRM super admin(s);
 *   3. a super admin opens the link, checks everything that will go, and approves;
 *   4. back in the company list, "Final delete" (+ type DELETE again) deletes the company.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_deletion_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->index();        // users.id of the company admin
            $table->string('company_name');
            $table->string('company_email')->nullable();
            // backing_up → pending_approval → approved → deleted   (or cancelled / failed)
            $table->string('status', 30)->default('backing_up')->index();
            $table->string('token', 80)->unique();                    // the emailed review link
            $table->text('reason')->nullable();
            $table->string('backup_path')->nullable();
            $table->unsignedBigInteger('backup_size')->nullable();
            $table->json('summary')->nullable();                      // what the company holds (counts per table)
            $table->text('error')->nullable();
            $table->json('emailed_to')->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->timestamp('company_deleted_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_deletion_requests');
    }
};
