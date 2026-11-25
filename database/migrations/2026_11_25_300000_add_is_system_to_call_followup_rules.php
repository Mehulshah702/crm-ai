<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Auto follow-up rules are built in: the system writes them for every company (app/CallFollowups/Services/BuiltInRules.php)
 * and nobody has to. This marks those rows, so the page and the code can tell them from a rule somebody wrote by hand
 * before they were built in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_followup_rules', function (Blueprint $table) {
            $table->boolean('is_system')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('call_followup_rules', function (Blueprint $table) {
            $table->dropColumn('is_system');
        });
    }
};
