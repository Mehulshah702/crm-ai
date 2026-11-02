<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** v5: numbers of office / company people. WhatsApp never turns them into leads. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('setu_office_contacts')) {
            Schema::create('setu_office_contacts', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('admin_id')->index();
                $t->string('phone', 32);
                $t->string('phone_key', 16);
                $t->string('name', 190)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->unique(['admin_id', 'phone_key']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('setu_office_contacts');
    }
};
