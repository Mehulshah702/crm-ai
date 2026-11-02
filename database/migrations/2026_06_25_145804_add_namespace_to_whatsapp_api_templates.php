<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_api_templates', function (Blueprint $table) {
            $table->string('namespace')->nullable()->after('template_name');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_api_templates', function (Blueprint $table) {
            $table->dropColumn('namespace');
        });
    }
};
