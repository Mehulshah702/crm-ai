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
        Schema::table('stage_change_rules', function (Blueprint $table) {
            $table->text('reminder_details')->nullable()->after('action_reminder');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stage_change_rules', function (Blueprint $table) {
            $table->dropColumn('reminder_details');
        });
    }
};
