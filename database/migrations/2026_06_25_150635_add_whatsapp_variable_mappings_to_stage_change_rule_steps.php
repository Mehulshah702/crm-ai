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
        Schema::table('stage_change_rule_steps', function (Blueprint $table) {
            $table->json('whatsapp_variable_mappings')->nullable()->after('whatsapp_template_id');
        });
    }

    public function down(): void
    {
        Schema::table('stage_change_rule_steps', function (Blueprint $table) {
            $table->dropColumn('whatsapp_variable_mappings');
        });
    }
};
