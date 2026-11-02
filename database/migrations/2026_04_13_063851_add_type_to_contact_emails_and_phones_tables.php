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
        Schema::table('contact_emails', function (Blueprint $table) {
            $table->string('type')->nullable()->after('email');
        });
        Schema::table('contact_phones', function (Blueprint $table) {
            $table->string('type')->nullable()->after('phone');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('contact_emails', 'type')) {
            Schema::table('contact_emails', function (Blueprint $table) {
                $table->dropColumn('type');
            });
        }
        if (Schema::hasColumn('contact_phones', 'type')) {
            Schema::table('contact_phones', function (Blueprint $table) {
                $table->dropColumn('type');
            });
        }
    }
};
