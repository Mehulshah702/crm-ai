<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_histories', function (Blueprint $table) {
            $table->dropColumn(['action_type', 'old_value', 'new_value']);
            $table->string('action', 60)->after('user_id');
            $table->string('description')->after('action');
            $table->json('meta')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('lead_histories', function (Blueprint $table) {
            $table->dropColumn(['action', 'description', 'meta']);
            $table->string('action_type')->after('user_id');
            $table->json('old_value')->nullable()->after('action_type');
            $table->json('new_value')->nullable()->after('old_value');
        });
    }
};
