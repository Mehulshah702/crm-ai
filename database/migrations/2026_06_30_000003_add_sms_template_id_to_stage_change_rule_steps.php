<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stage_change_rule_steps', function (Blueprint $table) {
            $table->foreignId('sms_template_id')
                ->nullable()
                ->after('whatsapp_template_id')
                ->constrained('sms_templates')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stage_change_rule_steps', function (Blueprint $table) {
            $table->dropForeign(['sms_template_id']);
            $table->dropColumn('sms_template_id');
        });
    }
};
