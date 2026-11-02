<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Email from the lead card: sending accounts, templates and sent-email history. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_mail_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->index();
            $table->string('name');                         // label shown in "From"
            $table->string('from_email');
            $table->string('from_name')->nullable();
            $table->string('driver', 10)->default('smtp');  // smtp | test (not delivered, logged only)
            $table->string('host')->nullable();
            $table->unsignedInteger('port')->nullable();
            $table->string('encryption', 10)->nullable();   // tls | ssl | null
            $table->string('username')->nullable();
            $table->text('password')->nullable();           // encrypted
            $table->text('signature')->nullable();          // HTML appended to every email
            $table->boolean('is_default')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('lead_email_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->index();
            $table->string('name');
            $table->string('subject')->nullable();
            $table->longText('body')->nullable();           // sanitized HTML with {placeholders}
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('lead_emails', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->index();
            $table->unsignedBigInteger('lead_id')->index();
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->unsignedBigInteger('template_id')->nullable();
            $table->string('from_email')->nullable();
            $table->text('to');                              // comma-separated
            $table->text('cc')->nullable();
            $table->string('subject')->nullable();
            $table->longText('body')->nullable();            // sanitized HTML as sent
            $table->json('attachments')->nullable();         // [{name, path, size, mime}]
            $table->string('status', 12)->default('sent');   // sent | test | failed
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_emails');
        Schema::dropIfExists('lead_email_templates');
        Schema::dropIfExists('lead_mail_accounts');
    }
};
