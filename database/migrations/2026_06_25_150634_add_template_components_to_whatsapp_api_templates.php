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
        Schema::table('whatsapp_api_templates', function (Blueprint $table) {
            $table->json('template_components')->nullable()->after('namespace');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_api_templates', function (Blueprint $table) {
            $table->dropColumn('template_components');
        });
    }
};
