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
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn('position');
            $table->string('pan_no')->nullable()->after('name');
            $table->string('adhaar_no')->nullable()->after('pan_no');
            $table->string('taluka')->nullable()->after('city');
            $table->string('district')->nullable()->after('taluka');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('position')->nullable()->after('name');
            $table->dropColumn(['pan_no', 'adhaar_no', 'taluka', 'district']);
        });
    }
};
