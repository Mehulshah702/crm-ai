<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stage_change_rules', function (Blueprint $table) {
            $table->boolean('action_sms')->default(false)->after('action_whatsapp_api');
        });
    }

    public function down(): void
    {
        Schema::table('stage_change_rules', function (Blueprint $table) {
            $table->dropColumn('action_sms');
        });
    }
};
