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
            $table->foreignId('whatsapp_template_id')->nullable()->constrained('whatsapp_api_templates')->nullOnDelete()->after('email_template_id');
        });
    }

    public function down(): void
    {
        Schema::table('stage_change_rule_steps', function (Blueprint $table) {
            $table->dropForeignIdFor(\App\Models\WhatsappApiTemplate::class, 'whatsapp_template_id');
            $table->dropColumn('whatsapp_template_id');
        });
    }
};
