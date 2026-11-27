<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The SetuCRM Helper (https://helper.setucrm.com) token of a company, set by the super admin
 * on the company create / edit form.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'helper_token')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('helper_token')->nullable()->after('phone');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'helper_token')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('helper_token');
            });
        }
    }
};
