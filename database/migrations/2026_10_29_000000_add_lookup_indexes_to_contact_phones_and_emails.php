<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phone and email are looked up by exact value on every row the Data Source
 * sheet sync and the webhooks bring in (the duplicate check), and neither
 * column was indexed, so each lookup read the whole table. Single-column
 * indexes, so neither replaces the contact_id foreign key's own index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_company_phones', function (Blueprint $table) {
            $table->index('phone');
        });

        Schema::table('contact_company_emails', function (Blueprint $table) {
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::table('contact_company_phones', function (Blueprint $table) {
            $table->dropIndex(['phone']);
        });

        Schema::table('contact_company_emails', function (Blueprint $table) {
            $table->dropIndex(['email']);
        });
    }
};
