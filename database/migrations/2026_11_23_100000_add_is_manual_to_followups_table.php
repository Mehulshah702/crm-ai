<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Manual call follow-ups: scheduled by hand (Automation › Call follow-ups ›
 * Manual call follow-ups) for a chosen lead, day and priority, in addition to
 * the stage-template ones. They are not cancelled when the lead changes stage.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('followups', 'is_manual')) {
            Schema::table('followups', function (Blueprint $table) {
                $table->boolean('is_manual')->default(false)->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('followups', 'is_manual')) {
            Schema::table('followups', function (Blueprint $table) {
                $table->dropColumn('is_manual');
            });
        }
    }
};
