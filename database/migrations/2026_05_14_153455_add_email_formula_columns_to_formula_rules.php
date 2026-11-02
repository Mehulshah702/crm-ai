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
        Schema::table('formula_rules', function (Blueprint $table) {
            $table->foreignId('action_true_email_marketing_template_id')
                ->nullable()
                ->after('action_true_priority_shift')
                ->constrained('email_marketing_templates')
                ->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('formula_rules', function (Blueprint $table) {
            $table->dropForeign(['action_true_email_marketing_template_id']);
            $table->dropColumn('action_true_email_marketing_template_id');
        });
    }
};
