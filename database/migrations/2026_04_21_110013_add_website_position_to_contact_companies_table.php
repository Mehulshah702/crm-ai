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
        Schema::table('contact_companies', function (Blueprint $table) {
            $table->string('website')->nullable()->after('gst_no');
            $table->string('position')->nullable()->after('website');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('contact_companies', function (Blueprint $table) {
            $table->dropColumn(['website', 'position']);
        });
    }
};
