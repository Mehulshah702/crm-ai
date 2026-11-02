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
        Schema::table('call_followup_template_items', function (Blueprint $table) {
            $table->dropForeign(['call_followup_type_id']);
            $table->dropColumn('call_followup_type_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('call_followup_template_items', function (Blueprint $table) {
            $table->foreignId('call_followup_type_id')->nullable()->constrained('call_followup_types')->cascadeOnDelete();
        });
    }
};
