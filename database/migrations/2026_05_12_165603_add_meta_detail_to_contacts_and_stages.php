<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Add meta_detail JSON column to contacts table
        Schema::table('contacts', function (Blueprint $table) {
            $table->json('meta_detail')->nullable()->after('destination');
        });

        // Add meta_detail_key column to data_source_stages table
        Schema::table('data_source_stages', function (Blueprint $table) {
            $table->string('meta_detail_key')->nullable()->after('webhook_column_mapping');
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn('meta_detail');
        });

        Schema::table('data_source_stages', function (Blueprint $table) {
            $table->dropColumn('meta_detail_key');
        });
    }
};
